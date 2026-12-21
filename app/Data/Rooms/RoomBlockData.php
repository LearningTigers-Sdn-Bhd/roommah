<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use App\Models\Rooms\RoomBlock;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One block row: its room and bed, its nights, and the state it is in today.
 */
#[TypeScript]
final class RoomBlockData extends Data
{
    public function __construct(
        public int $id,
        public int $room_id,
        public string $room_number,
        public ?int $bed_id,
        public ?string $bed_label,
        public string $room_type_name,
        public ?int $room_group_id,
        public int $nights,
        public string $reason,
        public string $starts_on,
        public string $ends_on,
        public ?string $notes,
        public string $state,
    ) {}

    public static function fromBlock(RoomBlock $block, CarbonImmutable $today): self
    {
        return new self(
            id: $block->id,
            room_id: $block->room_id,
            room_number: $block->room->number,
            bed_id: $block->bed_id,
            bed_label: $block->bed?->label,
            room_type_name: $block->room->roomType->name,
            room_group_id: $block->room->room_group_id,
            nights: (int) $block->starts_on->diffInDays($block->ends_on) + 1,
            reason: $block->reason->value,
            starts_on: $block->starts_on->toDateString(),
            ends_on: $block->ends_on->toDateString(),
            notes: $block->notes,
            state: self::state($block, $today),
        );
    }

    /**
     * Upcoming blocks start after today, in-progress blocks cover today. A block that was ended
     * early is ended whatever its dates say; one left open past its last night is past.
     */
    private static function state(RoomBlock $block, CarbonImmutable $today): string
    {
        if ($block->completed_at !== null) {
            return 'ended';
        }

        if ($block->starts_on->greaterThan($today)) {
            return 'upcoming';
        }

        if ($block->ends_on->greaterThanOrEqualTo($today)) {
            return 'in_progress';
        }

        return 'past';
    }
}
