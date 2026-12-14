<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Enums\DoorLocks\PasscodeStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Services\BusinessDates\PropertyToday;
use Illuminate\Database\Eloquent\Builder;

final class QueueStaffDoorLockReconciliation
{
    public function __construct(private PropertyToday $today) {}

    /**
     * @param  list<int>  $roomIds  Rooms whose checked-in stays may need a PIN.
     * @param  list<int>|null  $lockIds  Locks whose unresolved PINs need reconciling; null means all property locks.
     */
    public function __invoke(Property $property, array $roomIds, ?array $lockIds = []): void
    {
        if ($roomIds === [] && $lockIds === []) {
            return;
        }

        $units = ReservationUnit::query()->where('property_id', $property->id);
        $units->where(function (Builder $units) use ($property, $roomIds, $lockIds): void {
            if ($roomIds !== []) {
                $latestNightId = UnitNight::query()->select('id')
                    ->whereColumn('reservation_unit_id', 'reservation_units.id')
                    ->where('date', '<=', $this->today->date($property)->toDateString())
                    ->orderByDesc('date')->limit(1);

                $units->orWhere(static function (Builder $stays) use ($roomIds, $latestNightId): void {
                    $stays->where('status', UnitStatus::CheckedIn)->where(static function (Builder $current) use ($roomIds, $latestNightId): void {
                        $current->where(static function (Builder $dayUse) use ($roomIds): void {
                            $dayUse->where('stay_type', StayType::DayUse)
                                ->whereHas('dayUse', static fn (Builder $block) => $block->whereIn('room_id', $roomIds)->whereNull('released_at'));
                        })->orWhere(static function (Builder $overnight) use ($roomIds, $latestNightId): void {
                            $overnight->where('stay_type', StayType::Overnight)
                                ->whereHas('nights', static function (Builder $night) use ($roomIds, $latestNightId): void {
                                    $night->where('unit_nights.id', '=', $latestNightId)
                                        ->where(static fn (Builder $room) => $room->whereIn('room_id', $roomIds)
                                            ->orWhereHas('bed', static fn (Builder $bed) => $bed->whereIn('room_id', $roomIds)));
                                });
                        });
                    });
                });
            }

            if ($lockIds !== []) {
                $pins = DoorPasscode::query()->select('reservation_unit_id')->where('property_id', $property->id)
                    ->whereIn('status', PasscodeStatus::unresolved());
                if ($lockIds !== null) {
                    $pins->whereIn('door_lock_id', $lockIds);
                }
                $units->orWhereIn('id', $pins);
            }
        });

        foreach ($units->select('id')->lazyById() as $unit) {
            SyncStayPasscodesJob::dispatch($property->id, $unit->id)->afterCommit();
        }
    }
}
