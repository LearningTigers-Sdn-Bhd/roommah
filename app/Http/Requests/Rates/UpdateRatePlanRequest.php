<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Enums\Rates\EarlyDeparturePolicy;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\Weekday;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Support\Input;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class UpdateRatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        $merge = [
            'description' => Input::optionalText($this->input('description')),
            'day_use_from' => Input::optionalText($this->input('day_use_from')),
            'day_use_until' => Input::optionalText($this->input('day_use_until')),
            'min_rooms' => $this->input('min_rooms') === '' ? null : $this->input('min_rooms'),
            'max_rooms' => $this->input('max_rooms') === '' ? null : $this->input('max_rooms'),
            'group_rate_plan_id' => $this->input('group_rate_plan_id') === '' ? null : $this->input('group_rate_plan_id'),
        ];

        if (! is_array($name)) {
            $merge['name'] = Input::text($name);
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();
        $current = $this->ratePlan();
        $amount = ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'];

        return [
            'name' => [
                'bail', 'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $taken = RatePlan::query()
                        ->where('property_id', $property->id)
                        ->active()
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->whereKeyNot($current->id)
                        ->exists();

                    if ($taken) {
                        $fail(__('Another active rate plan already uses this name.'));
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'early_departure_policy' => ['sometimes', 'required', 'string', Rule::enum(EarlyDeparturePolicy::class)],
            'is_complimentary' => ['sometimes', 'boolean'],
            'arrival_weekdays' => ['sometimes', 'array'],
            'arrival_weekdays.*' => ['required', 'string', Rule::enum(Weekday::class), 'distinct'],
            ...$this->roomLimitRules($property, $current),
            ...match ($current->pricing_basis) {
                PricingBasis::Package => [],
                PricingBasis::PerRoom => ['extra_adult_amount' => $amount, 'extra_child_amount' => $amount],
                PricingBasis::PerGuest => ['single_supplement' => $amount],
                PricingBasis::PerBed => [],
                PricingBasis::DayUse => $this->dayUseRules(),
            },
        ];
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function roomLimitRules(Property $property, RatePlan $current): array
    {
        if (in_array($current->pricing_basis, [PricingBasis::PerBed, PricingBasis::DayUse], true)) {
            return [];
        }

        return [
            'min_rooms' => ['nullable', 'integer', 'between:1,200'],
            'max_rooms' => [
                'nullable', 'integer', 'between:1,200',
                ...(filled($this->input('min_rooms')) ? ['gte:min_rooms'] : []),
                'required_with:group_rate_plan_id',
            ],
            'group_rate_plan_id' => [
                'bail', 'nullable', 'integer', 'min:1', 'max:999999999999999999',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $group = RatePlan::query()
                        ->where('property_id', $property->id)
                        ->active()
                        ->whereKeyNot($current->id)
                        ->find((int) $value);

                    if ($group === null || in_array($group->pricing_basis, [PricingBasis::PerBed, PricingBasis::DayUse], true)) {
                        $fail(__('Pick another active rate plan of this property.'));

                        return;
                    }

                    if ($group->min_rooms === null || $group->min_rooms <= (int) $this->input('max_rooms')) {
                        $fail(__('Set Rooms per booking on :name to start above :max rooms first.', [
                            'name' => $group->name,
                            'max' => (int) $this->input('max_rooms'),
                        ]));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function dayUseRules(): array
    {
        $time = static fn (string $other): array => ['nullable', 'string', 'date_format:H:i', 'required_with:'.$other];

        return [
            'day_use_min_hours' => ['required', 'integer', 'between:1,24'],
            'day_use_max_hours' => ['required', 'integer', 'between:1,24', 'gte:day_use_min_hours'],
            'day_use_from' => $time('day_use_until'),
            'day_use_until' => [
                ...$time('day_use_from'),
                'after:day_use_from',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $from = $this->input('day_use_from');
                    $min = is_numeric($this->input('day_use_min_hours')) ? (int) $this->input('day_use_min_hours') : 0;

                    if (
                        is_string($from) && is_string($value) && $from !== '' && $value !== '' && $min > 0
                        && (strtotime('1970-01-01 '.$value) - strtotime('1970-01-01 '.$from)) < $min * 3600
                    ) {
                        $fail(__('The window must be at least :hours hours long, the minimum hours sold.', ['hours' => $min]));
                    }
                },
            ],
        ];
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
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
