<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use App\Models\Rooms\Bed;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One bed that can be picked in the block form.
 */
#[TypeScript]
final class RoomBlockBedData extends Data
{
    public function __construct(
        public int $id,
        public string $label,
    ) {}

    public static function fromBed(Bed $bed): self
    {
        return new self(id: $bed->id, label: $bed->label);
    }
}
