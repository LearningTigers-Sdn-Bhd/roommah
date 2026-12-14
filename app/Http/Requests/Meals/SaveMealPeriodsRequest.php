<?php

declare(strict_types=1);

namespace App\Http\Requests\Meals;

use App\Enums\Meals\MealType;
use App\Models\Meals\MealPeriod;
use App\Models\Property\Property;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class SaveMealPeriodsRequest extends FormRequest
{
    public const int MAX_PERIODS = 12;

    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $periods = $this->input('meal_periods');

        if (! is_array($periods)) {
            return;
        }

        $this->merge(['meal_periods' => array_map(
            static fn (mixed $period): mixed => is_array($period) && is_string($period['name'] ?? null)
                ? [...$period, 'name' => trim($period['name'])]
                : $period,
            $periods,
        )]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        $names = collect(array_values((array) $this->input('meal_periods')))
            ->map(static fn (mixed $period): string => is_array($period) && is_string($period['name'] ?? null) ? mb_strtolower($period['name']) : '');

        return [
            'meal_periods' => ['present', 'array', 'max:'.self::MAX_PERIODS],
            'meal_periods.*.id' => [
                'nullable', 'integer', 'distinct',
                Rule::exists(MealPeriod::class, 'id')->where('property_id', $property->id),
            ],
            'meal_periods.*.name' => [
                'required', 'string', 'max:100',
                static function (string $attribute, mixed $value, Closure $fail) use ($names): void {
                    if ($names->filter(fn (string $name): bool => $name === mb_strtolower((string) $value))->count() > 1) {
                        $fail(__('Another meal period already uses this name.'));
                    }
                },
            ],
            'meal_periods.*.meal_type' => ['required', Rule::enum(MealType::class)],
            'meal_periods.*.starts_at' => ['required', 'date_format:H:i'],
            'meal_periods.*.ends_at' => ['bail', 'required', 'date_format:H:i', 'after:meal_periods.*.starts_at'],
            'meal_periods.*.active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return list<array{id: int|null, name: string, meal_type: string, starts_at: string, ends_at: string, active: bool}>
     */
    public function periods(): array
    {
        /** @var list<array<string, mixed>> $periods */
        $periods = array_values((array) $this->validated('meal_periods'));

        return array_map(static fn (array $period): array => [
            'id' => isset($period['id']) ? (int) $period['id'] : null,
            'name' => (string) $period['name'],
            'meal_type' => (string) $period['meal_type'],
            'starts_at' => (string) $period['starts_at'],
            'ends_at' => (string) $period['ends_at'],
            'active' => filter_var($period['active'], FILTER_VALIDATE_BOOLEAN),
        ], $periods);
    }
}
