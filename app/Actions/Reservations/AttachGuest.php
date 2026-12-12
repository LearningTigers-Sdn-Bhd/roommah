<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\UnitCapacity;
use Illuminate\Support\Facades\DB;

/**
 * Attaches an active guest of the same property as an occupant of an open reservation unit.
 */
final class AttachGuest
{
    public function __construct(private UnitCapacity $capacity) {}

    public function __invoke(?User $actor, ReservationUnit $unit, Guest $guest): AttachGuestResult
    {
        return DB::transaction(function () use ($actor, $unit, $guest): AttachGuestResult {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);

            $found = Guest::query()
                ->where('property_id', $locked->property_id)
                ->notMerged()
                ->whereNull('anonymized_at')
                ->whereKey($guest->id)
                ->exists();

            if (! $found) {
                return AttachGuestResult::refused(AttachGuestResult::REFUSAL_GUEST_NOT_FOUND);
            }

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return AttachGuestResult::refused(AttachGuestResult::REFUSAL_UNIT_NOT_OPEN);
            }

            if ($locked->guests()->where('guest_id', $guest->id)->exists()) {
                return AttachGuestResult::refused(AttachGuestResult::REFUSAL_ALREADY_ATTACHED);
            }

            $guestCount = $locked->guests()->count();

            if ($guestCount >= $this->capacity->of($locked)) {
                return AttachGuestResult::refused(
                    $locked->roomType->sell_unit === SellUnit::Bed
                        ? AttachGuestResult::REFUSAL_BED_UNIT_FULL
                        : AttachGuestResult::REFUSAL_UNIT_FULL,
                );
            }

            $unitGuest = $locked->guests()->make([
                'guest_id' => $guest->id,
                'is_primary' => $guestCount === 0,
            ]);
            $unitGuest->save();

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.guest_attached')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'guest_id' => $guest->id,
                    'is_primary' => $unitGuest->is_primary,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest attached to unit');

            return AttachGuestResult::attached($unitGuest);
        });
    }
}
