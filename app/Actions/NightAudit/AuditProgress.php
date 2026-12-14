<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Jobs\NightAudit\NotifyNightAuditResultJob;
use App\Models\BusinessDates\BusinessDate;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditStep;
use App\Models\Platform\Activity;
use App\Services\NightAudit\AuditExceptions;
use App\Services\NightAudit\AuditOwnership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AuditProgress
{
    public function __construct(private AuditExceptions $exceptions) {}

    public function reconcileExceptions(NightAudit $audit, AuditOwnership $owner): void
    {
        DB::transaction(function () use ($audit, $owner): void {
            $stale = $this->exceptions->stale($audit->property_id);
            $ids = (clone $stale)->orderBy('id')->lockForUpdate()->pluck('id');
            $owner->lockForAudit($audit);
            $stale->whereKey($ids)->update([
                'resolved_at' => now(),
                'resolution_reason' => 'stay_status_changed',
            ]);
        });
    }

    public function start(NightAudit $audit, AuditStep $step): NightAuditStep
    {
        $row = $audit->steps()->firstOrNew(['property_id' => $audit->property_id, 'step' => $step]);

        if (! $row->exists) {
            $row->fill(['processed_count' => 0, 'failed_count' => 0, 'cursor_id' => null]);
        }

        $row->fill([
            'property_id' => $audit->property_id,
            'status' => AuditStepStatus::Running,
            'started_at' => now(),
            'finished_at' => null,
            'error_message' => null,
        ])->save();

        return $row;
    }

    public function finish(NightAuditStep $step, ?int $count = null): void
    {
        $step->update([
            'status' => AuditStepStatus::Completed,
            'processed_count' => $count ?? $step->processed_count,
            'finished_at' => now(),
        ]);
    }

    public function fail(NightAudit $audit, AuditOwnership $owner, AuditStep $step, string $code): NightAudit
    {
        return DB::transaction(function () use ($audit, $owner, $step, $code): NightAudit {
            $owner->lockForAudit($audit);
            $this->recordFailure($audit->refresh(), $step, $code);

            return $audit;
        });
    }

    /** Caller holds the property session lock. A crashed worker cannot still be working. */
    public function markInterrupted(int $propertyId, int $dateId, int $attempt): void
    {
        DB::transaction(function () use ($propertyId, $dateId, $attempt): void {
            $date = BusinessDate::query()->where('property_id', $propertyId)->where('status', BusinessDateStatus::Auditing->value)
                ->lockForUpdate()->find($dateId);

            if ($date === null) {
                return;
            }

            $audit = NightAudit::query()->where('property_id', $propertyId)->where('business_date_id', $dateId)
                ->where('attempt', $attempt)->where('status', AuditStatus::Running->value)->lockForUpdate()->first();

            if ($audit !== null) {
                $step = $this->pending($audit)[0] ?? AuditStep::CloseAndOpenNext;
                $this->recordFailure($audit, $step, 'worker_interrupted');
            }
        });
    }

    /** @return list<AuditStep> */
    public function pending(NightAudit $audit): array
    {
        $done = $audit->steps()->where('property_id', $audit->property_id)->where('status', AuditStepStatus::Completed->value)->get(['step'])->pluck('step')->all();

        return array_values(array_filter(AuditStep::cases(), static fn (AuditStep $step): bool => ! in_array($step, $done, true)));
    }

    public function log(NightAudit $audit, string $event, string $message, ?AuditStep $step = null, ?string $code = null): void
    {
        activity()->performedOn($audit)->causedBy($audit->runBy)->event($event)->withProperties([
            'business_date_id' => $audit->business_date_id,
            'attempt' => $audit->attempt,
            'step' => $step?->value,
            'code' => $code,
            'forced' => $audit->forced,
        ])->tap(static function (Activity $activity) use ($audit): void {
            $activity->property_id = $audit->property_id;
        })->log($message);
    }

    public function notifyAfterCommit(NightAudit $audit, ?AuditStep $step = null, ?string $code = null): void
    {
        $exceptions = [];
        if ($step === null) {
            foreach ($audit->exceptions()->where('property_id', $audit->property_id)->open()->pluck('message') as $message) {
                $reason = RecordAuditException::safeCode($message);
                $exceptions[$reason] = ($exceptions[$reason] ?? 0) + 1;
            }
        }
        $job = new NotifyNightAuditResultJob($audit->property_id, $audit->id, $audit->attempt, $step?->value, $code, $exceptions);
        DB::afterCommit(static function () use ($job): void {
            try {
                dispatch($job);
            } catch (Throwable $error) {
                Log::error('Night audit result delivery failed', ['audit_id' => $job->auditId, 'property_id' => $job->propertyId, 'attempt' => $job->attempt, 'exception_class' => $error::class]);
            }
        });
    }

    private function recordFailure(NightAudit $audit, AuditStep $step, string $code): void
    {
        $row = $audit->steps()->firstOrNew(['step' => $step]);
        $row->fill([
            'property_id' => $audit->property_id,
            'status' => AuditStepStatus::Failed,
            'finished_at' => now(),
            'error_message' => $code,
        ]);
        $row->started_at ??= now();
        $row->save();
        $audit->update(['status' => AuditStatus::Failed]);
        $this->log($audit, 'night-audit.failed', 'Night audit failed', $step, $code);
        $this->notifyAfterCommit($audit, $step, $code);
    }
}
