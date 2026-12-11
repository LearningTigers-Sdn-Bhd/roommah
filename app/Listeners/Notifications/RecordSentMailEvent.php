<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Actions\Notifications\RecordMailEvent;
use App\Enums\Notifications\MailStatus;
use App\Integrations\MillionSend\MillionSendTransport;
use App\Services\Notifications\MailSendTracker;
use Illuminate\Mail\Events\MessageSent;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

final class RecordSentMailEvent
{
    public function __construct(
        private readonly RecordMailEvent $record,
        private readonly MailSendTracker $tracker,
    ) {}

    public function handle(MessageSent $event): void
    {
        $tracked = $this->tracker->pull();
        $symfonySent = $event->sent->getSymfonySentMessage();
        $original = $symfonySent->getOriginalMessage();

        $email = match (true) {
            $original instanceof Email => $original,
            $original instanceof Message => MessageConverter::toEmail($original),
            default => $tracked['email'],
        };

        if (! $email instanceof Email) {
            return;
        }

        $notification = $event->data['__laravel_notification'] ?? $tracked['notification_type'];
        $status = MillionSendTransport::wasSuppressed($symfonySent)
            ? MailStatus::Suppressed
            : MailStatus::Sent;

        ($this->record)(
            email: $email,
            status: $status,
            notificationType: is_string($notification) ? $notification : null,
            propertyId: $tracked['property_id'],
            providerMessageId: MillionSendTransport::providerMessageId($symfonySent),
        );
    }
}
