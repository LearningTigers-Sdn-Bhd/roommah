<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use App\Models\Rooms\Bed;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One bed of a dorm room, and the values of its edit form.
 */
#[TypeScript]
final class BedData extends Data
{
    public function __construct(
        public int $id,
        public int $room_id,
        public string $label,
        public bool $archived,
    ) {}

    public static function fromBed(Bed $bed): self
    {
        return new self(
            id: $bed->id,
            room_id: $bed->room_id,
            label: $bed->label,
            archived: $bed->archived_at !== null,
        );
    }
}
