<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Actions\Housekeeping\SyncDormRoomStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Property\Property;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class UpdateRoomStatuses
{
    public function __construct(private readonly SyncDormRoomStatus $syncDormRoomStatus) {}

    /**
     * Runs inside the audit step transaction. Count changed rooms, not individual bunks.
     */
    public function __invoke(Property $property, CarbonImmutable $date): int
    {
        $nights = UnitNight::query()
            ->where('date', $date->toDateString())
            ->whereHas('reservationUnit', static fn ($units) => $units
                ->where('property_id', $property->id)
                ->where('stay_type', StayType::Overnight)
                ->where('status', UnitStatus::CheckedIn));
        $blocks = RoomBlock::query()->where('property_id', $property->id)->open()->overlapping($date, $date);
        $rooms = Room::query()->where('property_id', $property->id)->active()
            ->whereNotIn('id', (clone $blocks)->whereNull('bed_id')->select('room_id'));
        $beds = Bed::query()->active()
            ->whereIn('room_id', (clone $rooms)->select('id'))
            ->whereIn('id', (clone $nights)->select('bed_id'))
            ->whereNotIn('id', $blocks->whereNotNull('bed_id')->select('bed_id'));

        $eligible = array_filter(HousekeepingStatus::cases(), static fn (HousekeepingStatus $status): bool => $status->canTransitionTo(HousekeepingStatus::Dirty));
        $changes = [
            'status' => HousekeepingStatus::Dirty->value,
            'last_changed_by' => null,
            'last_changed_at' => now(),
        ];
        $changed = RoomStatus::query()
            ->whereIn('room_id', $rooms->whereIn('id', $nights->select('room_id'))->select('id'))
            ->whereIn('status', $eligible)
            ->update($changes);

        return $changed + $this->dirtyDormBeds($beds, $eligible, $changes);
    }

    /**
     * @param  Builder<Bed>  $beds
     * @param  array<int, HousekeepingStatus>  $eligible
     * @param  array<string, mixed>  $changes
     */
    private function dirtyDormBeds(Builder $beds, array $eligible, array $changes): int
    {
        $changed = 0;

        // Match housekeeping's lock order: the shared summary before any of its beds.
        RoomStatus::query()->whereIn('room_id', (clone $beds)->select('room_id'))
            ->with('room')->lockForUpdate()
            ->chunkById(100, function (Collection $summaries) use ($beds, $eligible, $changes, &$changed): void {
                BedStatus::query()
                    ->whereIn('bed_id', (clone $beds)->whereIn('room_id', $summaries->pluck('room_id'))->select('id'))
                    ->whereIn('status', $eligible)
                    ->update($changes);

                foreach ($summaries as $summary) {
                    if ($summary->status !== HousekeepingStatus::Dirty) {
                        ($this->syncDormRoomStatus)($summary->room);
                        $changed++;
                    }
                }
            });

        return $changed;
    }
}
