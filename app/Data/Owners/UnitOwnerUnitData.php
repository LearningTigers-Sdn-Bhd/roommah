<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Models\Owners\RoomOwnerContract;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One ownership of a unit, as staff see it.
 */
#[TypeScript]
final class UnitOwnerUnitData extends Data
{
    public function __construct(
        public int $contractId,
        public int $roomId,
        public string $roomNumber,
        public string $roomTypeName,
        public string $startsOn,
        public ?string $endsOn,
        public string $sharePercent,
    ) {}

    public static function fromContract(RoomOwnerContract $contract): self
    {
        return new self(
            contractId: $contract->id,
            roomId: $contract->room_id,
            roomNumber: $contract->room->number,
            roomTypeName: $contract->room->roomType->name,
            startsOn: $contract->starts_on->toDateString(),
            endsOn: $contract->ends_on?->toDateString(),
            sharePercent: $contract->owner_share_percent,
        );
    }
}
