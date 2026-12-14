<?php

declare(strict_types=1);

namespace App\Data\Meals;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The guests to feed at one meal period on one date. `guests` is adults plus children.
 */
#[TypeScript]
final class MealCountRowData extends Data
{
    public int $guests;

    public function __construct(
        public string $date,
        public int $mealPeriodId,
        public string $mealPeriodName,
        public int $adults,
        public int $children,
    ) {
        $this->guests = $adults + $children;
    }
}
