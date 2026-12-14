<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Features\WalkInBooking;
use App\Models\Property\Property;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Services\Availability\FreeUnits;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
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

        return $free !== [] && RoomStatus::query()->whereIntegerInRaw('room_id', $free)
            ->whereRelation('room', 'property_id', $type->property_id)
            ->whereIn('status', [HousekeepingStatus::Clean, HousekeepingStatus::Inspected])->exists();
    }
}
