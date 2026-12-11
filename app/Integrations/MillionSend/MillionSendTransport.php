<?php

declare(strict_types=1);

namespace App\Integrations\MillionSend;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;
use WeakMap;

final class MillionSendTransport extends AbstractTransport
{
    public const int CONNECT_TIMEOUT_SECONDS = 5;

    public const int TIMEOUT_SECONDS = 15;

    /**
     * Tracks messages whose recipients were all suppressed without adding
     * internal headers to the email.
     *
     * @var WeakMap<SentMessage, true>|null
     */
    private static ?WeakMap $suppressedMessages = null;

    /**
     * Tracks provider message IDs returned by MillionSend without adding
     * internal headers to the email.
     *
     * @var WeakMap<SentMessage, string>|null
     */
    private static ?WeakMap $providerIds = null;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        bool $requireHttps = true,
        ?EventDispatcherInterface $dispatcher = null,
    ) {
        $trimmedUrl = trim($baseUrl);
        $trimmedKey = trim($apiKey);

        if ($trimmedUrl === '') {
            throw new InvalidArgumentException('MILLIONSEND_BASE_URL is not configured.');
        }

        if ($trimmedKey === '') {
            throw new InvalidArgumentException('MILLIONSEND_API_KEY is not configured.');
        }

        if ($requireHttps && ! str_starts_with(strtolower($trimmedUrl), 'https://')) {
            throw new InvalidArgumentException('MILLIONSEND_BASE_URL must use HTTPS outside local and testing environments.');
        }

        parent::__construct($dispatcher);
    }

    public static function wasSuppressed(SentMessage $message): bool
    {
        return self::$suppressedMessages !== null && isset(self::$suppressedMessages[$message]);
    }

    public static function providerMessageId(SentMessage $message): ?string
    {
        return self::$providerIds !== null && isset(self::$providerIds[$message])
            ? self::$providerIds[$message]
            : null;
    }

    protected function doSend(SentMessage $message): void
    {
        if (DB::transactionLevel() > 0) {
            throw new TransportException('MillionSend cannot send mail from inside a database transaction.');
        }

        $original = $message->getOriginalMessage();

        if (! $original instanceof Message) {
            throw new TransportException('MillionSend cannot send a raw message.');
        }

        $email = MessageConverter::toEmail($original);

        $response = Http::withToken(trim($this->apiKey))
            ->acceptJson()
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS)
            ->withoutRedirecting()
            ->post(rtrim(trim($this->baseUrl), '/').'/emails', $this->payload($email));

        if ($response->successful()) {
            $providerId = $response->json('id');

            if (is_string($providerId) && $providerId !== '') {
                $message->setMessageId($providerId);
                self::rememberProviderId($message, $providerId);
            }

            return;
        }

        $errorName = $response->json('name');

        if ($response->status() === 422 && $errorName === 'all_recipients_suppressed') {
            self::markSuppressed($message);

            // Never log recipient addresses, subjects, or API keys.
            Log::warning('MillionSend skipped delivery: all recipients suppressed', [
                'recipients' => count($email->getTo()),
            ]);

            return;
        }

        $suffix = is_string($errorName) && $errorName !== '' ? ': '.$errorName : '';

        throw new TransportException(
            sprintf('MillionSend %d%s', $response->status(), $suffix),
            $response->status(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Email $email): array
    {
        $from = $email->getFrom();

        return array_filter([
            'from' => $from !== [] ? $from[0]->toString() : null,
            'to' => $this->addresses($email->getTo()),
            'cc' => $this->addresses($email->getCc()),
            'bcc' => $this->addresses($email->getBcc()),
            'reply_to' => $this->addresses($email->getReplyTo()),
            'subject' => $email->getSubject(),
            'html' => $email->getHtmlBody(),
            'text' => $email->getTextBody(),
            'attachments' => $this->attachments($email),
        ], static fn (mixed $value): bool => $value !== null && $value !== [] && $value !== '');
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(
            static fn (Address $address): string => $address->toString(),
            $addresses,
        ));
    }

    /**
     * @return list<array<string, string>>
     */
    private function attachments(Email $email): array
    {
        return array_values(array_map(
            static fn (DataPart $part): array => array_filter([
                'filename' => $part->getFilename(),
                'content' => base64_encode($part->getBody()),
                'content_type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'content_id' => $part->getDisposition() === 'inline' ? $part->getContentId() : null,
            ], static fn (?string $value): bool => $value !== null && $value !== ''),
            $email->getAttachments(),
        ));
    }

    private static function markSuppressed(SentMessage $message): void
    {
        self::$suppressedMessages ??= new WeakMap;
        self::$suppressedMessages[$message] = true;
    }

    private static function rememberProviderId(SentMessage $message, string $providerId): void
    {
        self::$providerIds ??= new WeakMap;
        self::$providerIds[$message] = $providerId;
    }

    public function __toString(): string
    {
        return 'millionsend';
    }
}
