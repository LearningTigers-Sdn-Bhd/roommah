<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Actions\Notifications\RecordMailEvent;
use App\Enums\Notifications\MailStatus;
use App\Services\Notifications\MailSendTracker;
use Symfony\Component\Mailer\Event\FailedMessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

final class RecordFailedMailEvent
{
    public function __construct(
        private readonly RecordMailEvent $record,
        private readonly MailSendTracker $tracker,
    ) {}

    public function handle(FailedMessageEvent $event): void
    {
        $tracked = $this->tracker->pull();
        $raw = $event->getMessage();

        $email = match (true) {
            $raw instanceof Email => $raw,
            $raw instanceof Message => MessageConverter::toEmail($raw),
            default => $tracked['email'],
        };

        if (! $email instanceof Email) {
            return;
        }

        ($this->record)(
            email: $email,
            status: MailStatus::Failed,
            notificationType: $tracked['notification_type'],
            propertyId: $tracked['property_id'],
            error: self::safeError($event->getError()),
        );
    }

    public static function safeError(Throwable $error): string
    {
        if ($error instanceof TransportException && str_starts_with($error->getMessage(), 'MillionSend ')) {
            return $error->getMessage();
        }

        return class_basename($error);
    }
}
