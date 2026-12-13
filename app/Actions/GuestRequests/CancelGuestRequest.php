<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CancelGuestRequest
{
    public function __invoke(User $actor, GuestRequest $request, string $note): GuestRequestResult
    {
        $trimmed = trim($note);

        if ($trimmed === '') {
            return GuestRequestResult::refused(GuestRequestRefusal::NoteRequired);
        }

        return DB::transaction(function () use ($actor, $request, $trimmed): GuestRequestResult {
            $locked = GuestRequest::query()
                ->where('property_id', $request->property_id)
                ->lockForUpdate()
                ->findOrFail($request->id);

            if ($locked->status === GuestRequestStatus::Cancelled) {
                return GuestRequestResult::done($locked);
            }

            if (! $locked->status->canTransitionTo(GuestRequestStatus::Cancelled)) {
                return GuestRequestResult::refused(GuestRequestRefusal::InvalidTransition);
            }

            $locked->forceFill([
                'status' => GuestRequestStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'resolution_note' => $trimmed,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest_request.cancelled')
                ->withProperties(['room_id' => $locked->room_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest request cancelled');

            return GuestRequestResult::done($locked);
        });
    }
}
