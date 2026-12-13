<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Events\GuestRequests\GuestRequestResolved;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\GuestRequests\GuestRequestDay;
use Illuminate\Support\Facades\DB;

final class ResolveGuestRequest
{
    public function __construct(
        private GuestRequestDay $day,
    ) {}

    public function __invoke(User $actor, GuestRequest $request, ?string $note = null): GuestRequestResult
    {
        return DB::transaction(function () use ($actor, $request, $note): GuestRequestResult {
            $locked = GuestRequest::query()
                ->where('property_id', $request->property_id)
                ->lockForUpdate()
                ->with('property')
                ->findOrFail($request->id);

            if ($locked->status === GuestRequestStatus::Resolved) {
                return GuestRequestResult::done($locked);
            }

            if (! $locked->status->canTransitionTo(GuestRequestStatus::Resolved)) {
                return GuestRequestResult::refused(GuestRequestRefusal::InvalidTransition);
            }

            $date = $this->day->editableDate($locked->property, lock: true);
            if ($date === null) {
                return GuestRequestResult::refused(GuestRequestRefusal::NoOpenDate);
            }

            $locked->forceFill([
                'status' => GuestRequestStatus::Resolved,
                'resolved_at' => now(),
                'resolved_business_date' => $date,
                'resolved_by' => $actor->id,
                'resolution_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest_request.resolved')
                ->withProperties(['room_id' => $locked->room_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest request resolved');

            GuestRequestResolved::dispatch($locked);

            return GuestRequestResult::done($locked);
        });
    }
}
