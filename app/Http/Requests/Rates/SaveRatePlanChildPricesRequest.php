<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class SaveRatePlanChildPricesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $ratePlan = $this->ratePlan();
        $groupIds = Property::query()->findOrFail($ratePlan->property_id)->ageGroups()->pluck('id')->all();

        return [
            'prices' => [
                'present', 'array',
                function (string $attribute, mixed $value, Closure $fail) use ($groupIds): void {
                    if (! is_array($value)) {
                        return;
                    }

                    $sent = [];

                    foreach ($value as $item) {
                        if (is_array($item) && isset($item['age_group_id']) && is_numeric($item['age_group_id'])) {
                            $sent[] = (int) $item['age_group_id'];
                        }
                    }

                    if (count($sent) !== count($groupIds) || array_diff($sent, $groupIds) !== []) {
                        $fail(__('The age groups changed. Reload the page and try again.'));
                    }
                },
            ],
            'prices.*.age_group_id' => ['required', 'integer', 'min:1', 'max:999999999999999999', 'distinct'],
            'prices.*.pricing' => ['required', 'string', Rule::enum(AgeBandPricing::class)],
            'prices.*.value' => [
                'bail', 'required_if:prices.*.pricing,percent,fixed', 'nullable', 'numeric', 'decimal:0,2',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $index = explode('.', $attribute)[1];
                    $pricing = $this->input("prices.{$index}.pricing");

                    if ($pricing === AgeBandPricing::Free->value || $value === null || ! is_numeric($value)) {
                        return;
                    }

                    $decimal = BigDecimal::of((string) $value);

                    if ($pricing === AgeBandPricing::Percent->value && ($decimal->isLessThanOrEqualTo(0) || $decimal->isGreaterThan(100))) {
                        $fail(__('Enter a percentage from 1 to 100.'));
                    }

                    if ($pricing === AgeBandPricing::Fixed->value && ($decimal->isNegative() || $decimal->isGreaterThan('9999999999'))) {
                        $fail(__('Enter an amount of 0 or more.'));
                    }
                },
            ],
        ];
    }

    /**
     * @return list<array{property_age_group_id: int, pricing: string, value: string|null}>
     */
    public function prices(): array
    {
        /** @var list<array{age_group_id: int|string, pricing: string, value?: string|int|float|null}> $validated */
        $validated = array_values($this->validated('prices'));

        return array_map(
            static fn (array $price): array => [
                'property_age_group_id' => (int) $price['age_group_id'],
                'pricing' => (string) $price['pricing'],
                'value' => isset($price['value']) ? (string) $price['value'] : null,
            ],
            $validated,
        );
    }

    private function ratePlan(): RatePlan
    {
        $ratePlan = $this->route('ratePlan');

        if (! $ratePlan instanceof RatePlan) {
            throw new LogicException('The rate plan route binding is missing.');
        }

        return $ratePlan;
    }
}
