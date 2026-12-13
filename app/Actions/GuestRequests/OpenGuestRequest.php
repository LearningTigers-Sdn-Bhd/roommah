<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Enums\GuestRequests\GuestRequestSource;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use App\Enums\Reservations\UnitStatus;
use App\Events\GuestRequests\GuestRequestOpened;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Services\GuestRequests\GuestRequestDay;
use Illuminate\Support\Facades\DB;

final class OpenGuestRequest
{
    public function __construct(
        private GuestRequestDay $day,
    ) {}

    public function __invoke(
        ?User $actor,
        Property $property,
        GuestRequestType $type,
        GuestRequestSource $source,
        string $details,
        ?ReservationUnit $stay,
        ?int $roomId,
    ): GuestRequestResult {
        if ($stay === null && $roomId === null) {
            return GuestRequestResult::refused(GuestRequestRefusal::NoTarget);
        }

        if ($stay !== null && $stay->property_id !== $property->id) {
            return GuestRequestResult::refused(GuestRequestRefusal::NoTarget);
        }

        if ($roomId !== null) {
            $roomOwned = Room::query()
                ->where('property_id', $property->id)
                ->whereKey($roomId)
                ->exists();

            if (! $roomOwned) {
                return GuestRequestResult::refused(GuestRequestRefusal::NoTarget);
            }
        }

        $date = $this->day->for($property);

        if ($stay !== null) {
            $allowedStatuses = $type->needsInHouseStay()
                ? [UnitStatus::CheckedIn]
                : [UnitStatus::CheckedIn, UnitStatus::CheckedOut];

            if (! in_array($stay->status, $allowedStatuses, true)) {
                return GuestRequestResult::refused(GuestRequestRefusal::StayNotInHouse);
            }

            $stayRoomIds = $this->roomIdsForStay($stay);

            if ($roomId !== null && ! in_array($roomId, $stayRoomIds, true)) {
                return GuestRequestResult::refused(GuestRequestRefusal::RoomMismatch);
            }

            if ($roomId === null) {
                $roomId = $this->roomForDate($stay, $date->toDateString()) ?? ($stayRoomIds[0] ?? null);
            }
        }

        $request = DB::transaction(function () use ($actor, $property, $type, $source, $details, $stay, $roomId, $date): GuestRequest {
            $record = new GuestRequest([
                'type' => $type,
                'source' => $source,
                'details' => trim($details),
            ]);
            $record->forceFill([
                'property_id' => $property->id,
                'reservation_unit_id' => $stay?->id,
                'room_id' => $roomId,
                'status' => GuestRequestStatus::Open,
                'opened_at' => now(),
                'opened_business_date' => $date->toDateString(),
                'opened_by' => $actor?->id,
            ])->save();

            activity()
                ->performedOn($record)
                ->causedBy($actor)
                ->event('guest_request.opened')
                ->withProperties([
                    'type' => $type->value,
                    'source' => $source->value,
                    'room_id' => $roomId,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Guest request opened');

            GuestRequestOpened::dispatch($record);

            return $record;
        });

        return GuestRequestResult::done($request);
    }

    /**
     * @return list<int>
     */
    private function roomIdsForStay(ReservationUnit $stay): array
    {
        $nights = UnitNight::query()
            ->where('reservation_unit_id', $stay->id)
            ->get(['room_id', 'bed_id']);

        $roomIds = $nights->pluck('room_id')->filter()->map(intval(...))->all();
        $bedIds = $nights->pluck('bed_id')->filter()->map(intval(...))->all();

        if ($bedIds !== []) {
            $bedRoomIds = Bed::query()->whereIn('id', $bedIds)->pluck('room_id')->map(intval(...))->all();
            $roomIds = [...$roomIds, ...$bedRoomIds];
        }

        return array_values(array_unique($roomIds));
    }

    private function roomForDate(ReservationUnit $stay, string $day): ?int
    {
        $night = UnitNight::query()
            ->where('reservation_unit_id', $stay->id)
            ->whereDate('date', $day)
            ->first(['room_id', 'bed_id']);

        if ($night === null) {
            return null;
        }

        if ($night->room_id !== null) {
            return (int) $night->room_id;
        }

        if ($night->bed_id !== null) {
            $bedRoom = Bed::query()->whereKey($night->bed_id)->value('room_id');

            return $bedRoom !== null ? (int) $bedRoom : null;
        }

        return null;
    }
}
