<?php

declare(strict_types=1);

namespace App\Jobs\NightAudit;

use App\Actions\Webhooks\DispatchWebhookEvent;
use App\Enums\Notifications\NotificationType;
use App\Enums\Staff\PermissionEnum;
use App\Enums\Webhooks\WebhookEvent;
use App\Models\NightAudit\NightAudit;
use App\Notifications\NightAudit\NightAuditResultNotification;
use App\Services\NightAudit\AuditResultSummary;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

final class NotifyNightAuditResultJob implements ShouldQueue
{
    use Queueable;

    /** @param array<string,int> $exceptions */
    public function __construct(
        public readonly int $propertyId,
        public readonly int $auditId,
        public readonly int $attempt,
        public readonly ?string $failedStep,
        public readonly ?string $failureCode,
        public readonly array $exceptions,
    ) {}

    public function handle(NotificationRecipients $recipients, AuditResultSummary $summary, DispatchWebhookEvent $webhooks): void
    {
        $audit = NightAudit::query()->where('property_id', $this->propertyId)->with(['property', 'businessDate'])->findOrFail($this->auditId);
        if ($this->failedStep === null) {
            $webhooks($audit->property, WebhookEvent::NightAuditCompleted, 'night_audit:'.$audit->id, ['night_audit' => [
                'id' => $audit->id,
                'business_date' => $audit->businessDate->date->toDateString(),
                'status' => $audit->status->value,
                'trigger' => $audit->trigger->value,
                'forced' => $audit->forced,
            ]]);
        }
        $type = $this->failedStep !== null ? NotificationType::NightAuditFailed
            : ($this->exceptions === [] ? NotificationType::NightAuditCompleted : NotificationType::NightAuditExceptions);
        $users = $recipients->forPermission($audit->property, $this->failedStep !== null ? PermissionEnum::NightAuditRun : PermissionEnum::NightAuditReceiveReport);
        if ($users->isEmpty()) {
            return;
        }
        // A resumed audit reuses its row. Deliver the outcome captured for this attempt.
        $lines = $this->failedStep === null ? $summary->completed($audit, $this->exceptions) : [
            __('Step :step failed (:reason).', ['step' => str_replace('_', ' ', $this->failedStep), 'reason' => str_replace('_', ' ', $this->failureCode ?? 'step_failed')]),
            __('Check the audit panel. If this attempt is still failed, resume from that step.'),
        ];
        Notification::send($users, new NightAuditResultNotification($type, $audit->property, $audit->businessDate->date->toDateString(), $this->attempt, array_sum($this->exceptions), $lines));
    }
}
