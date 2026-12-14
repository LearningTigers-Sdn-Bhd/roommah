<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditTrigger;
use App\Exceptions\ActionRefused;
use App\Models\NightAudit\NightAudit;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\NightAudit\AuditGate;
use App\Services\NightAudit\AuditLock;
use App\Services\NightAudit\AuditOwnership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

final class RunNightAudit
{
    public function __construct(
        private AuditLock $lock,
        private AuditGate $gate,
        private ClaimBusinessDate $claim,
        private AuditProgress $progress,
        private RunAuditSteps $items,
        private UpdateRoomStatuses $housekeeping,
        private AuditSnapshot $snapshot,
        private CloseAndOpenNext $close,
    ) {}

    public function __invoke(
        Property $property,
        int $businessDateId,
        AuditTrigger $trigger,
        ?User $actor = null,
        bool $force = false,
        ?string $reason = null,
        ?int $resumeAttempt = null,
    ): NightAudit {
        return $this->lock->run($property->id, function () use ($property, $businessDateId, $trigger, $actor, $force, $reason, $resumeAttempt): NightAudit {
            if ($trigger === AuditTrigger::Manual && $resumeAttempt !== null) {
                $this->gate->authorize($property->refresh(), $trigger, $actor, $force, $reason);
                $this->progress->markInterrupted($property->id, $businessDateId, $resumeAttempt);
            }

            $audit = ($this->claim)($property, $businessDateId, $trigger, $actor, $force, $reason, $resumeAttempt);

            return $this->execute($audit->load('businessDate', 'property.settings', 'runBy'));
        });
    }

    private function execute(NightAudit $audit): NightAudit
    {
        $owner = new AuditOwnership($audit);

        foreach ($this->progress->pending($audit) as $index => $step) {
            try {
                if ($index === 0) {
                    $this->progress->reconcileExceptions($audit, $owner);
                }

                if ($step === AuditStep::CloseAndOpenNext) {
                    return ($this->close)($audit, $owner);
                }

                $this->runStep($audit, $owner, $step);
            } catch (Throwable $exception) {
                $code = $exception instanceof ActionRefused ? RecordAuditException::safeCode($exception->errorCode) : 'step_failed';
                Log::error('Night audit step failed', [
                    'audit_id' => $audit->id,
                    'property_id' => $audit->property_id,
                    'step' => $step->value,
                    'exception_class' => $exception::class,
                ]);

                return $this->progress->fail($audit, $owner, $step, $code);
            }
        }

        throw new LogicException('An owned audit must have a pending close step.');
    }

    private function runStep(NightAudit $audit, AuditOwnership $owner, AuditStep $step): void
    {
        $row = DB::transaction(function () use ($audit, $owner, $step) {
            $owner->lockForAudit($audit);

            return $this->progress->start($audit, $step);
        });

        $date = $audit->businessDate->date;

        if ($step !== AuditStep::UpdateRoomStatuses && $step !== AuditStep::SnapshotStatistics) {
            ($this->items)($audit, $owner, $row, $date);
        }

        DB::transaction(function () use ($audit, $owner, $step, $row, $date): void {
            $owner->lockDate($audit->property_id);
            $count = match ($step) {
                AuditStep::UpdateRoomStatuses => ($this->housekeeping)($audit->property, $date),
                AuditStep::SnapshotStatistics => $this->writeSnapshot($audit, $owner),
                default => null,
            };
            $this->progress->finish($row, $count);
        });
    }

    private function writeSnapshot(NightAudit $audit, AuditOwnership $owner): int
    {
        ($this->snapshot)($audit, $owner);

        return 1;
    }
}
