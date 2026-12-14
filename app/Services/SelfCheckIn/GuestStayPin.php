<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Data\SelfCheckIn\GuestPinData;
use App\Enums\DoorLocks\PasscodeStatus;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Property\Property;
use App\Services\DoorLocks\DesiredStayPasscode;
use Illuminate\Support\Facades\DB;

final class GuestStayPin
{
    public function __construct(
        private StayAccess $access,
        private DesiredStayPasscode $desired,
        private ArrivalEligibility $eligibility,
    ) {}

    public function for(Property $property, int $grantId): GuestPinData
    {
        return DB::transaction(function () use ($property, $grantId): GuestPinData {
            $unit = $this->access->resolve($property, $grantId, forUpdate: true);
            if ($unit === null) {
                throw ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
            }
            if ($unit->status !== UnitStatus::CheckedIn) {
                return new GuestPinData('unavailable');
            }

            $connection = DoorLockConnection::query()->where('property_id', $property->id)->sharedLock()->first();
            $target = $connection === null ? null : $this->desired->for($unit, $connection);
            if ($target === null || $this->eligibility->credentialsRefusal($unit) !== null) {
                return new GuestPinData('unavailable');
            }

            $pin = DoorPasscode::query()->where('property_id', $property->id)->where('reservation_unit_id', $unit->id)
                ->whereIn('status', PasscodeStatus::unresolved())->first();
            if ($pin === null || ! $target->matches($pin)) {
                return new GuestPinData($pin?->status === PasscodeStatus::RevocationFailed ? 'failed' : 'pending');
            }

            if ($pin->status === PasscodeStatus::Failed || $pin->status === PasscodeStatus::RevocationFailed) {
                return new GuestPinData('failed', retryable: $pin->status === PasscodeStatus::Failed && $pin->retryable);
            }

            if ($pin->status !== PasscodeStatus::Active || $pin->valid_from->gt(now()) || $pin->valid_until->lte(now()) || $pin->code === null) {
                return new GuestPinData('pending');
            }

            $room = $target->lock->room()->where('property_id', $property->id)->firstOrFail(['number']);

            return new GuestPinData('ready', $pin->code, $pin->valid_from->toIso8601String(), $pin->valid_until->toIso8601String(), $room->number);
        });
    }
}
