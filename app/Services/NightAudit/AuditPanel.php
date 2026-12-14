<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Actions\NightAudit\AuditSnapshot;
use App\Actions\NightAudit\RecordAuditException;
use App\Data\NightAudit\AuditExceptionData;
use App\Data\NightAudit\AuditPanelData;
use App\Data\NightAudit\AuditRunData;
use App\Data\NightAudit\AuditStepData;
use App\Data\NightAudit\ReadinessGroup;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\Staff\PermissionEnum;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\FrontDesk\FrontDeskRefusals;

final class AuditPanel
{
    public function __construct(
        private CurrentBusinessDate $current,
        private PropertyToday $today,
        private AuditReadiness $readiness,
        private DueAudits $due,
        private AuditLock $lock,
        private FrontDeskRefusals $refusals,
        private ?AuditSnapshot $snapshot = null,
    ) {}

    public function forProperty(Property $property, User $actor): AuditPanelData
    {
        $date = $this->current->get($property);
        $local = $this->today->now($property);
        $groups = $date === null ? [] : $this->readiness->groups($property, $date, $actor);
        $blockers = count(array_filter($groups, static fn (ReadinessGroup $group): bool => $group->check->isBlocker()));
        $audits = NightAudit::query()->where('property_id', $property->id)->with(['businessDate', 'runBy', 'steps', 'exceptions' => fn ($q) => $q->orderBy('id')]);
        $active = $date === null ? null : (clone $audits)->where('business_date_id', $date->id)->first();
        $previous = $audits->where('status', AuditStatus::Completed)->latest('completed_at')->latest('id')->first();
        $interrupted = $active?->status === AuditStatus::Running && ! $this->lock->held($property->id);
        $force = $actor->can(PermissionEnum::NightAuditForce->value);
        $ended = $date !== null && $local->toDateString() > $date->date->toDateString();
        $status = match (true) {
            $active !== null => $interrupted ? 'interrupted' : $active->status->value,
            $date === null => 'no_business_date',
            ! $ended => 'not_ended',
            $blockers > 0 => 'blocked',
            default => 'ready',
        };

        return new AuditPanelData(
            $date === null ? null : ['id' => $date->id, 'date' => $date->date->toDateString(), 'status' => $date->status],
            $local->toDateString(), $local->toIso8601String(), $status, $blockers, count($groups) - $blockers, $groups,
            $active === null ? null : $this->runData($active), $previous === null ? null : $this->runData($previous),
            $date === null ? null : $this->due->dueAt($property, $date->date)?->toIso8601String(),
            ['run' => true, 'force' => $force, 'manage_reservations' => $actor->can(PermissionEnum::ReservationsManage->value)],
            $this->snapshot !== null,
            $this->snapshot !== null && $status === 'ready', $this->snapshot !== null && $status === 'blocked' && $force,
            $this->snapshot !== null && ($interrupted || $active?->status === AuditStatus::Failed),
        );
    }

    public function result(Property $property, int $auditId): AuditRunData
    {
        $audit = NightAudit::query()->where('property_id', $property->id)
            ->with(['businessDate', 'runBy', 'steps', 'exceptions' => fn ($q) => $q->orderBy('id')])->findOrFail($auditId);

        return $this->runData($audit);
    }

    private function runData(NightAudit $audit): AuditRunData
    {
        $steps = $audit->steps->keyBy(static fn ($row): string => $row->step->value);

        return new AuditRunData($audit->id, $audit->business_date_id, $audit->businessDate->date->toDateString(),
            $audit->trigger, $audit->status, $audit->attempt, $audit->run_by, $audit->runBy?->name,
            $audit->forced, $audit->force_reason, $audit->started_at->toIso8601String(), $audit->completed_at?->toIso8601String(),
            array_map(static fn (AuditStep $step): AuditStepData => AuditStepData::fromStep($step, $steps->get($step->value)), AuditStep::cases()),
            array_values($audit->exceptions->map(fn (NightAuditException $row): AuditExceptionData => AuditExceptionData::fromException(
                $row, $this->exceptionMessage(RecordAuditException::safeCode($row->message)),
            ))->all()));
    }

    private function exceptionMessage(string $code): string
    {
        return match ($code) {
            'overdue_departure_blocked' => __('Check out the guest or extend the stay manually.'),
            'departure_date_passed' => __('Check out the guest. A date that has closed cannot be extended by night audit.'),
            'day_use_not_extended' => __('Check out the day-use guest; the booking cannot extend overnight.'),
            'unexpected_error' => __('Review the stay and folio before resolving this exception.'),
            default => $this->refusals->message($code),
        };
    }
}
