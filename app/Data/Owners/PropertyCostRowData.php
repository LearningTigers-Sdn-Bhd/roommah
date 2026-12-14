<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Owners\CostAllocation;
use App\Enums\Owners\CostRecurrence;
use App\Enums\Owners\CostScope;
use App\Enums\Owners\PropertyCostCategory;
use App\Models\Owners\PropertyCost;
use App\Models\Rooms\Room;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One property cost in the staff list. `startsOn` and `endsOn` are `YYYY-MM-DD`: the first and the last day of a month.
 */
#[TypeScript]
final class PropertyCostRowData extends Data
{
    /**
     * @param  list<int>  $roomIds
     * @param  list<string>  $roomNumbers
     */
    public function __construct(
        public int $id,
        public string $name,
        public PropertyCostCategory $category,
        public string $amount,
        public CostRecurrence $recurrence,
        public string $startsOn,
        public ?string $endsOn,
        public CostScope $scope,
        public array $roomIds,
        public array $roomNumbers,
        public CostAllocation $allocation,
        public ?string $notes,
        public bool $archived,
    ) {}

    public static function fromCost(PropertyCost $cost): self
    {
        return new self(
            id: $cost->id,
            name: $cost->name,
            category: $cost->category,
            amount: $cost->amount,
            recurrence: $cost->recurrence,
            startsOn: $cost->starts_on->toDateString(),
            endsOn: $cost->ends_on?->toDateString(),
            scope: $cost->scope,
            roomIds: array_values($cost->rooms->map(static fn (Room $room): int => $room->id)->all()),
            roomNumbers: array_values($cost->rooms->map(static fn (Room $room): string => $room->number)->all()),
            allocation: $cost->allocation,
            notes: $cost->notes,
            archived: $cost->archived_at !== null,
        );
    }
}
