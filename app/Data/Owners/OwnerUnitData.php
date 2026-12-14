<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Models\Owners\RoomOwnerContract;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One of the owner's own ownerships. The share is not sent: it is part of the statements the owner reads.
 */
#[TypeScript]
final class OwnerUnitData extends Data
{
    public function __construct(
        public int $roomId,
        public string $roomNumber,
        public string $roomTypeName,
        public string $since,
        public ?string $until,
        public bool $current,
    ) {}

    public static function fromContract(RoomOwnerContract $contract, string $today): self
    {
        return new self(
            roomId: $contract->room_id,
            roomNumber: $contract->room->number,
            roomTypeName: $contract->room->roomType->name,
            since: $contract->starts_on->toDateString(),
            until: $contract->ends_on?->toDateString(),
            current: $contract->starts_on->toDateString() <= $today && ($contract->ends_on === null || $contract->ends_on->toDateString() >= $today),
        );
    }
}
