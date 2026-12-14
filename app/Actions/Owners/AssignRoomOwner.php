<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class AssignRoomOwner
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Gives a room to an owner from a date. Both ends are inclusive and no end means ongoing. The room row is locked,
     * so two staff members cannot assign overlapping windows, and the database exclusion constraint backs it up.
     */
    public function __invoke(
        Property $property,
        User $actor,
        UnitOwner $unitOwner,
        Room $room,
        CarbonImmutable $startsOn,
        string $share,
        ?CarbonImmutable $endsOn = null,
    ): RoomOwnerContract {
        try {
            return DB::transaction(function () use ($property, $actor, $unitOwner, $room, $startsOn, $share, $endsOn): RoomOwnerContract {
                $room = Room::query()->where('property_id', $property->id)->with('roomType')->lockForUpdate()->find($room->id);
                $owner = UnitOwner::query()->where('property_id', $property->id)->find($unitOwner->id);

                if (! $room instanceof Room || ! $owner instanceof UnitOwner
                    || $owner->archived_at !== null
                    || $room->archived_at !== null
                    || $room->roomType->sell_unit !== SellUnit::Room) {
                    throw ActionRefused::because(__('This unit or unit owner is not available for ownership.'), 'ownership_unavailable');
                }

                if ($endsOn !== null && $endsOn->lessThan($startsOn)) {
                    throw ActionRefused::because(__('The last night owned cannot be before the first.'), 'ownership_dates');
                }

                if ($this->overlaps($room, $startsOn, $endsOn)) {
                    throw $this->overlap();
                }

                return $this->create($property, $actor, $owner, $room, $startsOn, $endsOn, $share);
            });
        } catch (QueryException $exception) {
            throw ($exception->errorInfo[0] ?? null) === '23P01' ? $this->overlap() : $exception;
        }
    }

    private function create(Property $property, User $actor, UnitOwner $owner, Room $room, CarbonImmutable $startsOn, ?CarbonImmutable $endsOn, string $share): RoomOwnerContract
    {
        $contract = new RoomOwnerContract([
            'room_id' => $room->id,
            'unit_owner_id' => $owner->id,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'owner_share_percent' => $share,
        ]);
        $contract->property_id = $property->id;
        $contract->save();

        ($this->log)($owner, $actor, $property->id, 'unit-owner.room-assigned', 'Unit assigned to unit owner', [
            'room_id' => $room->id,
            'contract_id' => $contract->id,
            'starts_on' => $startsOn->toDateString(),
            'owner_share_percent' => $contract->owner_share_percent,
        ]);

        return $contract;
    }

    private function overlaps(Room $room, CarbonImmutable $startsOn, ?CarbonImmutable $endsOn): bool
    {
        return RoomOwnerContract::query()
            ->where('room_id', $room->id)
            ->when($endsOn !== null, fn ($query) => $query->whereDate('starts_on', '<=', $endsOn?->toDateString()))
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $startsOn->toDateString()))
            ->exists();
    }

    private function overlap(): ActionRefused
    {
        return ActionRefused::because(__('This unit already has an owner on some of these dates. End the earlier ownership first.'), 'ownership_overlap');
    }
}
