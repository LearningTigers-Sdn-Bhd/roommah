<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Enums\Rates\PricingBasis;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Services\Rates\RatePlanCoverage;
use App\Support\Input;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

final class CreateRatePlanRequest extends FormRequest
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
            'pricing_basis' => [
                'bail', 'required', 'string', Rule::enum(PricingBasis::class),
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $basis = PricingBasis::tryFrom((string) $value);

                    if ($basis !== null && ! in_array($basis, PricingBasis::availableFor($property), true)) {
                        $fail(__('Per bed rate plans are not available yet.'));
                    }
                },
            ],
            'fixed_nights' => ['exclude_unless:pricing_basis,package', 'required', 'integer', 'between:0,30'],
            'package_unit' => ['exclude_unless:pricing_basis,package', 'required', 'in:per_guest,per_room'],
            'day_use_min_hours' => ['exclude_unless:pricing_basis,day_use', 'required', 'integer', 'between:1,24'],
            'day_use_max_hours' => ['exclude_unless:pricing_basis,day_use', 'required', 'integer', 'between:1,24', 'gte:day_use_min_hours'],
            'room_type_ids' => ['nullable', 'array'],
            'room_type_ids.*' => ['integer', 'min:1', 'max:999999999999999999', 'distinct'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(RatePlanCoverage $coverage): array
    {
        return [
            function (Validator $validator) use ($coverage): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $property = $this->property();
                if ($this->input('pricing_basis') === 'package' && $this->integer('fixed_nights') === 0 && $this->roomTypeIds() !== []) {
                    $validator->errors()->add('room_type_ids', __('Remove room types from the day tour.'));
                }
                $eligible = $coverage->sellableRoomTypeIds(
                    $property->id,
                    PricingBasis::from($this->string('pricing_basis')->value()),
                );

                if (array_diff($this->roomTypeIds(), $eligible) !== []) {
                    $validator->errors()->add('room_type_ids', __('This plan cannot sell one of the chosen room types.'));
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ratePlanAttributes(): array
    {
        $validated = $this->validated();

        return array_filter([
            'fixed_nights' => $validated['fixed_nights'] ?? null,
            'package_unit' => $validated['package_unit'] ?? null,
            'name' => (string) $validated['name'],
            'pricing_basis' => (string) $validated['pricing_basis'],
            'day_use_min_hours' => isset($validated['day_use_min_hours']) ? (int) $validated['day_use_min_hours'] : null,
            'day_use_max_hours' => isset($validated['day_use_max_hours']) ? (int) $validated['day_use_max_hours'] : null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return list<int>
     */
    public function roomTypeIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('room_type_ids') ?? [];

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
