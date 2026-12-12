<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Data\Rates\RateRestrictionsData;
use App\Enums\Rates\PricingBasis;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;
use Spatie\LaravelData\Optional;

final class SaveRateCalendarChangesRequest extends FormRequest
{
    public const int MAX_CHANGES = 200;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();
        $changes = $this->input('changes');
        $indexes = is_array($changes) ? array_keys($changes) : [];
        $dayUseIds = RatePlan::query()->where('property_id', $property->id)->where('pricing_basis', PricingBasis::DayUse->value)->pluck('id')->all();
        $derivedIds = RatePlan::query()->where('property_id', $property->id)->whereNotNull('parent_rate_plan_id')->pluck('id')->all();
        $maxAdults = RoomType::query()->where('property_id', $property->id)->pluck('max_adults', 'id');

        $rules = [
            'changes' => ['required', 'array', 'min:1', 'max:'.self::MAX_CHANGES],
        ];

        foreach ($indexes as $index) {
            $change = $changes[$index];
            $planId = is_array($change) && is_numeric($change['rate_plan_id'] ?? null) ? (int) $change['rate_plan_id'] : null;
            $roomTypeId = is_array($change) && is_numeric($change['room_type_id'] ?? null) ? (int) $change['room_type_id'] : null;
            $isDayUse = $planId !== null && in_array($planId, $dayUseIds, true);
            $isDerived = $planId !== null && in_array($planId, $derivedIds, true);
            $prefix = 'changes.'.$index;

            $rules += [
                $prefix.'.rate_plan_id' => ['bail', 'required', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('rate_plans', 'id')->where('property_id', $property->id)],
                $prefix.'.room_type_id' => ['bail', 'required', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('room_types', 'id')->where('property_id', $property->id)],
                $prefix.'.date' => ['required', 'string', 'date_format:Y-m-d'],
                $prefix.'.amount' => [($isDayUse || $isDerived) ? 'prohibited' : 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
                $prefix.'.occupancy' => [($isDayUse || $isDerived) ? 'prohibited' : 'nullable', 'array'],
                $prefix.'.occupancy.*.adults' => [
                    'required', 'integer', 'min:1', 'max:50', 'distinct',
                    function (string $attribute, mixed $value, Closure $fail) use ($maxAdults, $roomTypeId): void {
                        $limit = $roomTypeId !== null ? (int) ($maxAdults[$roomTypeId] ?? 0) : 0;

                        if (is_numeric($value) && (int) $value > $limit) {
                            $fail(__('That is more adults than the room type sleeps.'));
                        }
                    },
                ],
                $prefix.'.occupancy.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
                $prefix.'.restrictions' => ['nullable', 'array'],
                $prefix.'.restrictions.min_stay' => [$isDayUse ? 'prohibited' : 'nullable', 'integer', 'min:1', 'max:365'],
                $prefix.'.restrictions.max_stay' => [
                    $isDayUse ? 'prohibited' : 'nullable', 'integer', 'min:1', 'max:365',
                    function (string $attribute, mixed $value, Closure $fail) use ($prefix): void {
                        $min = $this->input($prefix.'.restrictions.min_stay');

                        if ($value !== null && is_numeric($value) && is_numeric($min) && (int) $value < (int) $min) {
                            $fail(__('The max stay cannot be below the min stay.'));
                        }
                    },
                ],
                $prefix.'.restrictions.closed_to_arrival' => [$isDayUse ? 'prohibited' : 'boolean'],
                $prefix.'.restrictions.closed_to_departure' => [$isDayUse ? 'prohibited' : 'boolean'],
                $prefix.'.restrictions.stop_sell' => ['boolean'],
            ];
        }

        return $rules;
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $seen = [];
            $changes = $this->input('changes');

            if (! is_array($changes)) {
                return;
            }

            foreach ($changes as $index => $change) {
                if (! is_array($change)) {
                    continue;
                }

                $planId = is_scalar($change['rate_plan_id'] ?? null) ? (string) $change['rate_plan_id'] : '';
                $roomId = is_scalar($change['room_type_id'] ?? null) ? (string) $change['room_type_id'] : '';
                $date = is_scalar($change['date'] ?? null) ? (string) $change['date'] : '';
                $key = $planId.'|'.$roomId.'|'.$date;

                if (isset($seen[$key])) {
                    $validator->errors()->add('changes.'.$index.'.date', __('Each date can be changed once for a plan and room type.'));
                }

                $seen[$key] = true;
            }
        }];
    }

    /**
     * @return list<array{rate_plan_id: int, room_type_id: int, date: string, amount: string|null, occupancy: list<array{adults: int, amount: string}>, restrictions: RateRestrictionsData}>
     */
    public function changes(): array
    {
        /** @var list<array<string, mixed>> $validated */
        $validated = array_values($this->validated('changes'));

        return array_map(function (array $change): array {
            $restrictions = is_array($change['restrictions'] ?? null) ? $change['restrictions'] : [];
            $hasAmount = array_key_exists('amount', $change) && $change['amount'] !== null && $change['amount'] !== '';
            $amount = $hasAmount ? (string) $change['amount'] : null;

            return [
                'rate_plan_id' => (int) $change['rate_plan_id'],
                'room_type_id' => (int) $change['room_type_id'],
                'date' => (string) $change['date'],
                'amount' => $amount,
                'occupancy' => $amount === null ? [] : array_map(
                    static fn (array $price): array => ['adults' => (int) $price['adults'], 'amount' => (string) $price['amount']],
                    array_values($change['occupancy'] ?? []),
                ),
                'restrictions' => new RateRestrictionsData(
                    minStay: array_key_exists('min_stay', $restrictions) ? $this->nullableInt($restrictions['min_stay']) : new Optional,
                    maxStay: array_key_exists('max_stay', $restrictions) ? $this->nullableInt($restrictions['max_stay']) : new Optional,
                    closedToArrival: array_key_exists('closed_to_arrival', $restrictions) ? (bool) $restrictions['closed_to_arrival'] : new Optional,
                    closedToDeparture: array_key_exists('closed_to_departure', $restrictions) ? (bool) $restrictions['closed_to_departure'] : new Optional,
                    stopSell: array_key_exists('stop_sell', $restrictions) ? (bool) $restrictions['stop_sell'] : new Optional,
                ),
            ];
        }, $validated);
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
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
