<?php

declare(strict_types=1);

namespace App\Enums\Meals;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Which meal a property's meal period is. Other covers anything outside the three, such as hi-tea or supper.
 */
#[TypeScript]
enum MealType: string
{
    case Breakfast = 'breakfast';
    case Lunch = 'lunch';
    case Dinner = 'dinner';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Breakfast => __('Breakfast'),
            self::Lunch => __('Lunch'),
            self::Dinner => __('Dinner'),
            self::Other => __('Other'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
