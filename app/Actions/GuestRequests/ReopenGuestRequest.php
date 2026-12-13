<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\GuestRequests\GuestRequestDay;
use Illuminate\Support\Facades\DB;

final class ReopenGuestRequest
{
    public function __construct(
        private GuestRequestDay $day,
    ) {}

    public function __invoke(User $actor, GuestRequest $request): GuestRequestResult
    {
        return DB::transaction(function () use ($actor, $request): GuestRequestResult {
            $locked = GuestRequest::query()
                ->where('property_id', $request->property_id)
                ->lockForUpdate()
                ->with('property')
                ->findOrFail($request->id);

            if ($locked->status === GuestRequestStatus::Open) {
                return GuestRequestResult::done($locked);
            }

            if (! $locked->status->canTransitionTo(GuestRequestStatus::Open) || $locked->status === GuestRequestStatus::InProgress) {
                return GuestRequestResult::refused(GuestRequestRefusal::InvalidTransition);
            }

            if (
                $locked->status === GuestRequestStatus::Resolved
                && $locked->resolved_business_date?->toDateString() !== $this->day->editableDate($locked->property, lock: true)
            ) {
                return GuestRequestResult::refused(GuestRequestRefusal::ResolvedOnClosedDate);
            }

            $locked->forceFill([
                'status' => GuestRequestStatus::Open,
                'resolved_at' => null,
                'resolved_business_date' => null,
                'resolved_by' => null,
                'cancelled_at' => null,
                'cancelled_by' => null,
                'resolution_note' => null,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest_request.reopened')
                ->withProperties(['room_id' => $locked->room_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest request reopened');

            return GuestRequestResult::done($locked);
        });
    }
}
