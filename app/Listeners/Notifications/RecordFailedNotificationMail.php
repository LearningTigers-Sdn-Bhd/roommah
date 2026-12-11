<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Actions\Notifications\RecordMailEvent;
use App\Enums\Notifications\MailStatus;
use App\Services\Notifications\MailSendTracker;
use Illuminate\Notifications\Events\NotificationFailed;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Fallback failure recorder for mailers that do not dispatch Symfony's FailedMessageEvent.
 * Skips when FailedMessageEvent already pulled and logged the pending email.
 */
final class RecordFailedNotificationMail
{
    public function __construct(
        private readonly RecordMailEvent $record,
        private readonly MailSendTracker $tracker,
    ) {}

    public function handle(NotificationFailed $event): void
    {
        if ($event->channel !== 'mail' || ! $this->tracker->hasPendingEmail()) {
            return;
        }

        $tracked = $this->tracker->pull();
        $email = $tracked['email'];

        if (! $email instanceof Email) {
            return;
        }

        $exception = $event->data['exception'] ?? null;
        $error = $exception instanceof Throwable
            ? RecordFailedMailEvent::safeError($exception)
            : 'MailDeliveryFailed';

        ($this->record)(
            email: $email,
            status: MailStatus::Failed,
            notificationType: $tracked['notification_type'] ?? $event->notification::class,
            propertyId: $tracked['property_id'],
            error: $error,
        );
    }
}
