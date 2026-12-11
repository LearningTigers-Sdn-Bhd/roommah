<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\MailStatus;
use App\Models\Notifications\MailEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ApplyMailDeliveryEvent
{
    /**
     * @var array<string, MailStatus>
     */
    private const array STATUS_BY_TYPE = [
        'email.delivered' => MailStatus::Delivered,
        'email.bounced' => MailStatus::Bounced,
        'email.complained' => MailStatus::Complained,
        'email.failed' => MailStatus::Failed,
        'email.suppressed' => MailStatus::Suppressed,
    ];

    /**
     * Returns:
     * - 'ignored'   when the webhook event type is not tracked
     * - 'missing'   when no mail_events row has this provider_message_id yet
     * - 'unchanged' when the row exists but the transition is not allowed (repeated/late)
     * - 'applied'   when the row was updated
     */
    public function __invoke(string $type, string $providerMessageId, ?string $reason = null): string
    {
        $status = self::STATUS_BY_TYPE[$type] ?? null;

        if ($status === null) {
            return 'ignored';
        }

        return DB::transaction(function () use ($providerMessageId, $status, $reason): string {
            $event = MailEvent::query()
                ->where('provider_message_id', $providerMessageId)
                ->latest('sent_at')
                ->lockForUpdate()
                ->first();

            if ($event === null) {
                return 'missing';
            }

            if (! $event->status->canTransitionTo($status)) {
                return 'unchanged';
            }

            $event->forceFill([
                'status' => $status,
                'error' => $reason !== null && $reason !== ''
                    ? Str::limit(self::withoutAddresses($reason), 500, '')
                    : $event->error,
            ])->save();

            return 'applied';
        });
    }

    /**
     * Mail servers repeat the recipient in their bounce text. The log keeps recipients encrypted only.
     */
    private static function withoutAddresses(string $reason): string
    {
        return (string) preg_replace('/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/u', '[email]', $reason);
    }
}
