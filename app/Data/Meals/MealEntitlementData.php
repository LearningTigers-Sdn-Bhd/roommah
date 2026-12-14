<?php

declare(strict_types=1);

namespace App\Data\Meals;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Meals owed to one stay on one date at one meal period.
 */
#[TypeScript]
final class MealEntitlementData extends Data
{
    public function __construct(
        public string $date,
        public int $mealPeriodId,
        public string $mealPeriodName,
        public int $guests,
    ) {}
}
