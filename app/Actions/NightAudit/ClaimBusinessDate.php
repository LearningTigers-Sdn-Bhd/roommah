<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\NightAudit\NightAudit;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\NightAudit\AuditGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ClaimBusinessDate
{
    public function __construct(private AuditGate $gate) {}

    public function __invoke(
        Property $property,
        int $businessDateId,
        AuditTrigger $trigger,
        ?User $actor = null,
        bool $force = false,
        ?string $reason = null,
        ?int $resumeAttempt = null,
    ): NightAudit {
        return DB::transaction(function () use ($property, $businessDateId, $trigger, $actor, $force, $reason, $resumeAttempt): NightAudit {
            // Serialize settings and lifecycle changes without blocking FK checks in ledger writes.
            $property = Property::query()->lock('for no key update')->findOrFail($property->id);
            $this->gate->authorize($property, $trigger, $actor, $force, $reason);
            $date = $property->businessDates()->current()->lockForUpdate()->first();

            if ($date === null) {
                throw ActionRefused::because(__('Open a business date before running night audit.'), 'no_business_date');
            }

            if ($date->id !== $businessDateId) {
                throw ActionRefused::because(__('The business date has changed. Refresh the audit panel.'), 'stale_business_date', 409);
            }

            if ($date->status === BusinessDateStatus::Auditing) {
                return $this->resume($property, $date, $trigger, $actor, $resumeAttempt);
            }

            if ($resumeAttempt !== null) {
                throw ActionRefused::because(__('This business date has no failed audit to resume.'), 'stale_audit', 409);
            }

            $this->gate->checkNew($property, $date, $trigger, $force);

            return $this->claim($date, $trigger, $actor, $force ? trim((string) $reason) : null);
        });
    }

    private function claim(BusinessDate $date, AuditTrigger $trigger, ?User $actor, ?string $reason): NightAudit
    {
        $date->update(['status' => BusinessDateStatus::Auditing]);
        $audit = NightAudit::query()->create([
            'property_id' => $date->property_id,
            'business_date_id' => $date->id,
            'trigger' => $trigger,
            'status' => AuditStatus::Running,
            'run_by' => $actor?->id,
            'forced' => $reason !== null,
            'force_reason' => $reason,
            'started_at' => now(),
            'attempt' => 1,
            'owner_token' => Str::uuid()->toString(),
        ]);
        $audit->steps()->create([
            'property_id' => $date->property_id,
            'step' => AuditStep::ClaimBusinessDate,
            'status' => AuditStepStatus::Completed,
            'processed_count' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
        $this->log($audit, 'night-audit.started', 'Night audit started', $actor);

        return $audit;
    }

    private function resume(Property $property, BusinessDate $date, AuditTrigger $trigger, ?User $actor, ?int $attempt): NightAudit
    {
        $audit = NightAudit::query()->where('property_id', $property->id)->where('business_date_id', $date->id)->lockForUpdate()->first();

        if ($audit === null || $audit->status === AuditStatus::Running || $trigger === AuditTrigger::Scheduled) {
            throw ActionRefused::because(__('An audit already owns this business date.'), 'already_running', 409);
        }

        if ($audit->status !== AuditStatus::Failed || $attempt !== $audit->attempt) {
            throw ActionRefused::because(__('Refresh the audit panel and resume its failed attempt.'), 'stale_audit', 409);
        }

        $audit->update([
            'status' => AuditStatus::Running,
            'run_by' => $actor?->id,
            'attempt' => $attempt + 1,
            'owner_token' => Str::uuid()->toString(),
        ]);
        $this->log($audit, 'night-audit.resumed', 'Night audit resumed', $actor);

        return $audit;
    }

    private function log(NightAudit $audit, string $event, string $message, ?User $actor): void
    {
        activity()->performedOn($audit)->causedBy($actor)->event($event)->withProperties([
            'business_date_id' => $audit->business_date_id,
            'trigger' => $audit->trigger->value,
            'attempt' => $audit->attempt,
            'forced' => $audit->forced,
            'force_reason' => $audit->force_reason,
        ])->tap(static function (Activity $activity) use ($audit): void {
            $activity->property_id = $audit->property_id;
        })->log($message);
    }
}
