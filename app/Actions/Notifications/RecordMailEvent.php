<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\MailStatus;
use App\Models\Notifications\MailEvent;
use App\Services\Notifications\MailActorResolver;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Throwable;

final class RecordMailEvent
{
    public function __construct(
        private readonly MailActorResolver $actors,
    ) {}

    /**
     * Record a single mail attempt. Never stores the body and never throws on DB failure,
     * so a logging failure cannot fail a queued mail job and cause duplicate delivery.
     */
    public function __invoke(
        Email $email,
        MailStatus $status,
        ?string $notificationType = null,
        ?int $propertyId = null,
        ?string $providerMessageId = null,
        ?string $error = null,
    ): ?MailEvent {
        try {
            $recipients = $email->getTo();
            $recipient = ($recipients[0] ?? null)?->getAddress() ?? '';
            $actor = $this->actors->current();

            return MailEvent::query()->create([
                'property_id' => $propertyId ?? $actor['property_id'],
                'actor_type' => $actor['type'],
                'actor_user_id' => $actor['user_id'],
                'notification_type' => $notificationType !== null ? class_basename($notificationType) : null,
                'recipient' => $recipient,
                'recipient_hmac' => MailEvent::recipientHmac($recipient),
                'recipient_count' => count($recipients),
                'subject' => Str::limit((string) $email->getSubject(), 255, ''),
                'status' => $status,
                'provider_message_id' => $providerMessageId,
                'error' => $error !== null ? Str::limit($error, 500, '') : null,
                'sent_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
