<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StartGuestRequest
{
    public function __invoke(User $actor, GuestRequest $request): GuestRequestResult
    {
        return DB::transaction(function () use ($actor, $request): GuestRequestResult {
            $locked = GuestRequest::query()
                ->where('property_id', $request->property_id)
                ->lockForUpdate()
                ->findOrFail($request->id);

            if ($locked->status === GuestRequestStatus::InProgress) {
                return GuestRequestResult::done($locked);
            }

            if ($locked->status !== GuestRequestStatus::Open) {
                return GuestRequestResult::refused(GuestRequestRefusal::InvalidTransition);
            }

            $locked->forceFill([
                'status' => GuestRequestStatus::InProgress,
                'started_at' => $locked->started_at ?? now(),
                'assigned_to' => $locked->assigned_to ?? $actor->id,
                'assigned_at' => $locked->assigned_at ?? now(),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest_request.started')
                ->withProperties(['room_id' => $locked->room_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest request started');

            return GuestRequestResult::done($locked);
        });
    }
}
