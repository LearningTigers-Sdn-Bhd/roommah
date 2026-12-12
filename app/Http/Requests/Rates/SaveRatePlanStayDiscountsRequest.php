<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Enums\Rates\StayDiscountType;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveRatePlanStayDiscountsRequest extends FormRequest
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
        return [
            'discounts' => ['present', 'array', 'max:20'],
            'discounts.*.min_nights' => ['required', 'integer', 'between:2,365', 'distinct'],
            'discounts.*.discount_type' => ['required', 'string', Rule::enum(StayDiscountType::class)],
            'discounts.*.value' => [
                'bail', 'required', 'numeric', 'decimal:0,2',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $index = explode('.', $attribute)[1];
                    $type = $this->input("discounts.{$index}.discount_type");

                    if (! is_numeric($value)) {
                        return;
                    }

                    $decimal = BigDecimal::of((string) $value);

                    if ($type === StayDiscountType::Percent->value && ($decimal->isLessThanOrEqualTo(0) || $decimal->isGreaterThan(100))) {
                        $fail(__('Enter a percentage from 1 to 100.'));
                    }

                    if ($type === StayDiscountType::Amount->value && ($decimal->isLessThanOrEqualTo(0) || $decimal->isGreaterThan('9999999999'))) {
                        $fail(__('Enter an amount above 0.'));
                    }
                },
            ],
            'discounts.*.per_room' => ['sometimes', 'boolean'],
            'discounts.*.from_night' => [
                'required', 'integer', 'min:1', 'max:365',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $index = explode('.', $attribute)[1];
                    $minNights = $this->input("discounts.{$index}.min_nights");

                    if (is_numeric($value) && is_numeric($minNights) && (int) $value > (int) $minNights) {
                        $fail(__('Start from a night no later than the minimum nights.'));
                    }
                },
            ],
        ];
    }

    /**
     * @return list<array{min_nights: int, discount_type: string, value: string, per_room: bool, from_night: int}>
     */
    public function discounts(): array
    {
        /** @var list<array{min_nights: int|string, discount_type: string, value: string|int|float, per_room?: mixed, from_night: int|string}> $validated */
        $validated = array_values($this->validated('discounts'));

        return array_map(
            static fn (array $discount): array => [
                'min_nights' => (int) $discount['min_nights'],
                'discount_type' => (string) $discount['discount_type'],
                'value' => (string) $discount['value'],
                'per_room' => filter_var($discount['per_room'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'from_night' => (int) $discount['from_night'],
            ],
            $validated,
        );
    }
}
