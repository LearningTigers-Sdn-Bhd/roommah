<?php

declare(strict_types=1);

namespace App\Data\Meals;

use App\Enums\Meals\MealType;
use App\Models\Meals\MealPeriod;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the meal periods form. Times are `HH:MM`.
 */
#[TypeScript]
final class MealPeriodData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public MealType $mealType,
        public string $startsAt,
        public string $endsAt,
        public bool $active,
    ) {}

    public static function fromModel(MealPeriod $period): self
    {
        return new self(
            $period->id,
            $period->name,
            $period->meal_type,
            substr($period->starts_at, 0, 5),
            substr($period->ends_at, 0, 5),
            $period->active,
        );
    }
}
