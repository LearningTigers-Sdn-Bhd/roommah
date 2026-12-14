<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Features\WalkInBooking;
use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Services\Availability\FreeUnits;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Pennant\Feature;

final class WalkInAvailability
{
    public function __construct(private PropertyToday $today, private CurrentBusinessDate $dates, private FreeUnits $free) {}

    public function day(Property $property): CarbonImmutable
    {
        $this->guard($property);
        $local = $this->today->now($property);
        $date = $this->dates->get($property);
        if ($date?->status !== BusinessDateStatus::Open || $date->date->toDateString() !== $local->toDateString()
            || $local->format('H:i') >= '23:00') {
            throw ActionRefused::because(__('Walk-in booking is closed for today. Ask the front desk for help.'), 'walk_in_closed', 409);
        }

        return CarbonImmutable::parse($local->toDateString(), 'UTC');
    }

    public function guard(Property $property): void
    {
        if (! Feature::for($property)->active(WalkInBooking::class)) {
            throw ActionRefused::because(__('Walk-in booking is not available.'), 'walk_in_disabled', 404);
        }
    }

    public function hasReadyRoom(RoomType $type, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        if ($type->sell_unit !== SellUnit::Room) {
            return false;
        }
        $free = array_map(static fn ($room): int => $room->id, $this->free->forStay($type, $from, $to));

        if ($free === []) {
            return false;
        }

        $ready = RoomStatus::query()->whereIntegerInRaw('room_id', $free)
            ->whereRelation('room', 'property_id', $type->property_id)
            ->whereIn('status', [HousekeepingStatus::Clean, HousekeepingStatus::Inspected])->count();

        // A paid walk-in still needs a clean room until assigned. FreeUnits already excludes assigned rooms.
        $held = BookingHold::query()->where('property_id', $type->property_id)->whereNull('booking_client_id')
            ->where('arrival_date', '<', $to->toDateString())->where('departure_date', '>', $from->toDateString())
            ->whereRelation('lines', 'room_type_id', $type->id)
            ->where(static fn (Builder $holds) => $holds->open()->orWhere(static fn (Builder $confirmed) => $confirmed
                ->where('booking_holds.status', BookingHoldStatus::Confirmed)
                ->whereHas('reservation.units', static fn (Builder $units) => $units
                    ->where('property_id', $type->property_id)->where('room_type_id', $type->id)->where('status', UnitStatus::Confirmed)
                    ->whereHas('nights', static fn (Builder $nights) => $nights->where('date', $from->toDateString())->whereNull('room_id')))))
            ->count();

        return $ready > $held;
    }
}
