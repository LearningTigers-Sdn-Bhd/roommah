<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\AssignmentResult;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\PropertySetting;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;

/**
 * Runs AutoAssignRooms for a Confirmed overnight unit with unassigned nights when auto_assign_rooms is enabled.
 */
final class AutoAssignBookedUnit
{
    public function __construct(private AutoAssignRooms $autoAssignRooms) {}

    public function __invoke(?User $actor, ReservationUnit $unit): ?AssignmentResult
    {
        $isOn = (bool) PropertySetting::query()
            ->where('property_id', $unit->property_id)
            ->value('auto_assign_rooms');

        if (! $isOn || $unit->status !== UnitStatus::Confirmed || $unit->stay_type !== StayType::Overnight) {
            return null;
        }

        $hasOpenNight = $unit->nights()->whereNull('room_id')->whereNull('bed_id')->exists();

        return $hasOpenNight ? ($this->autoAssignRooms)($actor, $unit) : null;
    }
}
