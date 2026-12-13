<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Events\GuestRequests\GuestRequestAssigned;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Platform\Activity;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AssignGuestRequest
{
    public function __invoke(User $actor, GuestRequest $request, ?User $assignee): GuestRequestResult
    {
        if ($assignee !== null) {
            $belongs = PropertyMembership::query()
                ->where('property_id', $request->property_id)
                ->where('user_id', $assignee->id)
                ->exists();

            if (! $belongs || $assignee->deactivated_at !== null) {
                return GuestRequestResult::refused(GuestRequestRefusal::AssigneeNotAllowed);
            }
        }

        return DB::transaction(function () use ($actor, $request, $assignee): GuestRequestResult {
            $locked = GuestRequest::query()
                ->where('property_id', $request->property_id)
                ->lockForUpdate()
                ->findOrFail($request->id);

            if (! $locked->status->isOpenWork()) {
                return GuestRequestResult::refused(GuestRequestRefusal::InvalidTransition);
            }

            if ($locked->assigned_to === $assignee?->id) {
                return GuestRequestResult::done($locked);
            }

            $from = $locked->assigned_to;
            $locked->forceFill([
                'assigned_to' => $assignee?->id,
                'assigned_at' => $assignee !== null ? now() : null,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest_request.assigned')
                ->withProperties(['from' => $from, 'to' => $assignee?->id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest request assigned');

            if ($assignee !== null) {
                GuestRequestAssigned::dispatch($locked, $actor, $assignee);
            }

            return GuestRequestResult::done($locked);
        });
    }
}
