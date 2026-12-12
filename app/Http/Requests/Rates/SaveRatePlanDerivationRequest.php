<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Enums\Rates\RateDerivation;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveRatePlanDerivationRequest extends FormRequest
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
            'parent_rate_plan_id' => ['nullable', 'integer', 'min:1', 'max:999999999999999999'],
            'derivation' => ['required_with:parent_rate_plan_id', 'nullable', 'string', Rule::enum(RateDerivation::class)],
            'direction' => ['required_with:parent_rate_plan_id', 'nullable', 'string', Rule::in(['down', 'up'])],
            'value' => [
                'bail', 'required_with:parent_rate_plan_id', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (
                        $this->input('derivation') === RateDerivation::Percent->value
                        && $this->input('direction') === 'down'
                        && is_numeric($value)
                        && BigDecimal::of((string) $value)->isGreaterThanOrEqualTo(100)
                    ) {
                        $fail(__('Enter a percentage below 100.'));
                    }
                },
            ],
        ];
    }

    public function parentId(): ?int
    {
        $parentId = $this->validated('parent_rate_plan_id');

        return $parentId === null ? null : (int) $parentId;
    }

    public function derivation(): ?RateDerivation
    {
        $derivation = $this->validated('derivation');

        return is_string($derivation) ? RateDerivation::from($derivation) : null;
    }

    public function signedValue(): ?string
    {
        $value = $this->validated('value');

        if ($value === null || $this->validated('parent_rate_plan_id') === null) {
            return null;
        }

        $clean = ltrim((string) $value, '-');

        return $this->validated('direction') === 'down' ? '-'.$clean : $clean;
    }
}
