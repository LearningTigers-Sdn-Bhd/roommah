<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Enums\Rates\RateDerivation;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Support\Input;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class CreateDerivedRatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (! is_array($name)) {
            $this->merge(['name' => Input::text($name)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();

        return [
            'name' => [
                'bail', 'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $taken = RatePlan::query()
                        ->where('property_id', $property->id)
                        ->active()
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->exists();

                    if ($taken) {
                        $fail(__('Another active rate plan already uses this name.'));
                    }
                },
            ],
            'derivation' => ['required', 'string', Rule::enum(RateDerivation::class)],
            'direction' => ['required', 'string', Rule::in(['down', 'up'])],
            'value' => [
                'bail', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999',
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
            'room_type_ids' => ['required', 'array', 'min:1'],
            'room_type_ids.*' => ['integer', 'min:1', 'max:999999999999999999', 'distinct'],
        ];
    }

    public function derivation(): RateDerivation
    {
        return RateDerivation::from((string) $this->validated('derivation'));
    }

    public function signedValue(): string
    {
        $value = ltrim((string) $this->validated('value'), '-');

        return $this->validated('direction') === 'down' ? '-'.$value : $value;
    }

    /**
     * @return list<int>
     */
    public function roomTypeIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('room_type_ids');

        return array_values(array_unique(array_map(intval(...), $ids)));
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}
