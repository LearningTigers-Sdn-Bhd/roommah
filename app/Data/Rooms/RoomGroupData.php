<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use App\Models\Rooms\RoomGroup;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One room group on the rooms page.
 */
#[TypeScript]
final class RoomGroupData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}

    public static function fromRoomGroup(RoomGroup $group): self
    {
        return new self(id: $group->id, name: $group->name);
    }
}
