<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Events\GuestRequests\GuestRequestAssigned;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Staff\ActivePropertyStaff;
use Illuminate\Support\Facades\DB;

final class AssignGuestRequest
{
    public function __construct(private ActivePropertyStaff $staff) {}

    public function __invoke(User $actor, GuestRequest $request, ?int $assigneeId): GuestRequestResult
    {
        return DB::transaction(function () use ($actor, $request, $assigneeId): GuestRequestResult {
            $assignee = $assigneeId === null ? null : $this->staff->query($request->property_id)->sharedLock()->find($assigneeId);
            if ($assigneeId !== null && $assignee === null) {
                return GuestRequestResult::refused(GuestRequestRefusal::AssigneeNotAllowed);
            }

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
