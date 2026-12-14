<?php

declare(strict_types=1);

namespace App\Data\Channels;

use App\Models\Channels\ChannelRoomTypeMapping;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ChannelSyncedRoomTypeData extends Data
{
    /**
     * @param  list<array{id: int, name: string}>  $ratePlans
     */
    public function __construct(
        public int $mappingId,
        public string $name,
        public array $ratePlans,
    ) {}

    /**
     * @param  list<array{id: int, name: string}>  $ratePlans
     */
    public static function fromMapping(ChannelRoomTypeMapping $mapping, array $ratePlans): self
    {
        return new self(
            mappingId: $mapping->id,
            name: $mapping->roomType->name,
            ratePlans: $ratePlans,
        );
    }
}
