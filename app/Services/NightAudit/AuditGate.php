<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Property\PropertyStatus;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;

final class AuditGate
{
    public function __construct(private PropertyToday $today, private AuditUnits $units, private DueAudits $due) {}

    public function authorize(Property $property, AuditTrigger $trigger, ?User $actor, bool $force, ?string $reason): void
    {
        if ($property->status !== PropertyStatus::Live) {
            throw ActionRefused::because(__('Make this property live before running night audit.'), 'property_not_live');
        }

        if ($trigger === AuditTrigger::Scheduled) {
            if ($actor !== null || $force) {
                throw ActionRefused::because(__('Scheduled audits cannot force close.'), 'audit_forbidden', 403);
            }

            return;
        }

        if ($actor === null || ! $this->allows($property, $actor, PermissionEnum::NightAuditRun)
            || ($force && ! $this->allows($property, $actor, PermissionEnum::NightAuditForce))) {
            throw ActionRefused::because(__('You do not have permission to start this night audit.'), 'audit_forbidden', 403);
        }

        if ($force && (trim((string) $reason) === '' || mb_strlen((string) $reason) > 500)) {
            throw ActionRefused::because(__('Enter a reason for bypassing blockers (up to 500 characters).'), 'reason_required');
        }
    }

    public function allows(Property $property, User $actor, PermissionEnum $permission): bool
    {
        if (! PropertyMembership::query()->where('property_id', $property->id)->where('user_id', $actor->id)
            ->active()->whereHas('user', static fn ($q) => $q->whereNull('deactivated_at'))->exists()) {
            return false;
        }

        $previous = getPermissionsTeamId();
        setPermissionsTeamId($property->id);
        $actor->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $actor->can($permission->value);
        } finally {
            setPermissionsTeamId($previous);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    public function checkNew(Property $property, BusinessDate $date, AuditTrigger $trigger, bool $force): void
    {
        if ($this->today->date($property)->toDateString() <= $date->date->toDateString()) {
            throw ActionRefused::because(__('Wait until after midnight in the property time zone.'), 'business_date_not_ended');
        }

        if ($trigger === AuditTrigger::Scheduled) {
            $due = $this->due->dueAt($property, $date->date);

            if ($due === null || now()->lt($due)) {
                throw ActionRefused::because(__('Automatic night audit is disabled or not due yet.'), 'audit_not_due');
            }
        }

        if (! $force && $this->units->missingAssignment($property->id, $date->date)->exists()) {
            throw ActionRefused::because(__('Assign rooms or beds to the in-house stays on the readiness panel.'), 'blocked_by_readiness');
        }
    }
}
