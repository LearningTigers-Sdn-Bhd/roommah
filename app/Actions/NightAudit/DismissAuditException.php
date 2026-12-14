<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\NightAudit\AuditTrigger;
use App\Exceptions\ActionRefused;
use App\Models\NightAudit\NightAuditException;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\NightAudit\AuditGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DismissAuditException
{
    public function __construct(private AuditGate $gate) {}

    public function __invoke(Property $property, User $actor, int $exceptionId, string $reason): void
    {
        $this->gate->authorize($property, AuditTrigger::Manual, $actor, false, null);

        DB::transaction(function () use ($property, $actor, $exceptionId, $reason): void {
            $exception = NightAuditException::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($exceptionId);

            if ($exception->resolved_at !== null) {
                throw ActionRefused::because(__('This exception is already resolved.'), 'exception_not_open');
            }

            $reason = Str::trim($reason);

            if ($reason === '') {
                throw ActionRefused::because(__('Enter a reason for dismissing this exception.'), 'reason_required');
            }

            if (mb_strlen($reason) > 1000) {
                throw ActionRefused::because(__('The dismissal reason must not exceed 1,000 characters.'), 'reason_too_long');
            }

            $exception->update(['resolved_at' => now(), 'resolved_by' => $actor->id, 'resolution_reason' => $reason]);

            activity()
                ->performedOn($exception->unit->reservation ?? $exception)
                ->causedBy($actor)
                ->event('night_audit.exception_dismissed')
                ->withProperties([
                    'property_id' => $property->id,
                    'reservation_unit_id' => $exception->reservation_unit_id,
                    'night_audit_exception_id' => $exception->id,
                    'reason' => $reason,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Night audit exception dismissed');
        });
    }
}
