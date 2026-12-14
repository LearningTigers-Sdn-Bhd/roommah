<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Rooms\RoomBlock;
use Carbon\CarbonImmutable;

/**
 * The rooms and beds that a room block keeps off sale on each date: house use (the Owner use reason) and out of order
 * (every other reason). A whole-room block on a dorm counts every active bed of it, and a unit blocked twice on one
 * night counts once. For dates still ahead only open blocks count; a closed date also counts a block that ended early.
 */
final class BlockedUnitCounts
{
    /**
     * @return array<string, array{house_use: int, out_of_order: int}> Keyed by `Y-m-d`
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $closed): array
    {
        $blocks = RoomBlock::query()
            ->where('room_blocks.property_id', $property->id)
            ->when(! $closed, static fn ($query) => $query->whereNull('room_blocks.completed_at'))
            ->where('room_blocks.starts_on', '<=', $to->toDateString())
            ->where('room_blocks.ends_on', '>=', $from->toDateString())
            ->whereHas('room', static fn ($rooms) => $rooms->whereNull('archived_at'))
            ->with(['room.roomType', 'room.beds' => static fn ($beds) => $beds->whereNull('archived_at')])
            ->orderBy('room_blocks.id')
            ->get();
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));
        $counted = [];
        $counts = [];

        foreach ($blocks as $block) {
            $units = $this->units($block);
            $first = max($block->starts_on->toDateString(), $from->toDateString());
            $last = min($block->ends_on->toDateString(), $to->toDateString());

            if ($block->completed_at !== null) {
                $last = min($last, $block->completed_at->setTimezone($timeZone)->subDay()->toDateString());
            }

            for ($day = CarbonImmutable::parse($first); $day->toDateString() <= $last; $day = $day->addDay()) {
                $date = $day->toDateString();
                $counts[$date] ??= ['house_use' => 0, 'out_of_order' => 0];

                foreach ($units as $unit) {
                    if (isset($counted[$date][$unit])) {
                        continue;
                    }

                    $counted[$date][$unit] = true;
                    $counts[$date][$block->reason === RoomBlockReason::OwnerUse ? 'house_use' : 'out_of_order']++;
                }
            }
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    private function units(RoomBlock $block): array
    {
        if ($block->room->roomType->sell_unit === SellUnit::Room) {
            return $block->bed_id === null ? ['room:'.$block->room_id] : [];
        }

        $beds = $block->bed_id === null ? $block->room->beds : $block->room->beds->where('id', $block->bed_id);

        return array_values($beds->map(static fn ($bed): string => 'bed:'.$bed->id)->all());
    }
}
