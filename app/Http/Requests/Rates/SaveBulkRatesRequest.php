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
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use LogicException;
use Spatie\LaravelData\Optional;

final class SaveBulkRatesRequest extends FormRequest
{
    public const int MAX_DAYS = SaveRatesRequest::MAX_DAYS;

    public const int MAX_PLANS = 50;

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
        $dayUseIds = RatePlan::query()->where('property_id', $property->id)->where('pricing_basis', PricingBasis::DayUse->value)->pluck('id')->all();
        $linked = DB::table('rate_plan_room_types')
            ->join('room_types', 'room_types.id', '=', 'rate_plan_room_types.room_type_id')
            ->whereNull('room_types.archived_at')
            ->where('room_types.property_id', $property->id)
            ->get(['rate_plan_room_types.rate_plan_id', 'rate_plan_room_types.room_type_id'])
            ->groupBy('rate_plan_id')
            ->map(static fn ($rows): array => $rows->pluck('room_type_id')->map(intval(...))->all());
        $maxAdults = RoomType::query()->where('property_id', $property->id)->pluck('max_adults', 'id');

        return [
            'from' => ['required', 'string', 'date_format:Y-m-d'],
            'to' => [
                'required', 'string', 'date_format:Y-m-d', 'after_or_equal:from',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $from = $this->input('from');

                    if (is_string($from) && is_string($value)) {
                        try {
                            if (Date::parse($from)->diffInDays(Date::parse($value)) >= self::MAX_DAYS) {
                                $fail(__('Pick at most :days days.', ['days' => self::MAX_DAYS]));
                            }
                        } catch (\Throwable) {
                            // Handled by date_format rule.
                        }
                    }
                },
            ],
            'plans' => ['required', 'array', 'min:1', 'max:'.self::MAX_PLANS],
            'plans.*.rate_plan_id' => [
                'bail', 'required', 'integer', 'min:1', 'max:999999999999999999', 'distinct',
                Rule::exists('rate_plans', 'id')->where('property_id', $property->id),
                function (string $attribute, mixed $value, Closure $fail) use ($dayUseIds): void {
                    if (in_array((int) $value, $dayUseIds, true)) {
                        $fail(__('A Day use plan is edited on its own.'));
                    }
                },
            ],
            'plans.*.room_types' => ['required', 'array', 'min:1'],
            'plans.*.room_types.*.room_type_id' => [
                'bail', 'required', 'integer', 'min:1', 'max:999999999999999999',
                function (string $attribute, mixed $value, Closure $fail) use ($linked): void {
                    $planId = $this->input('plans.'.explode('.', $attribute)[1].'.rate_plan_id');
                    $planRoomIds = is_numeric($planId) ? $linked->get((int) $planId, []) : [];

                    if (! in_array((int) $value, $planRoomIds, true)) {
                        $fail(__('This rate plan does not sell that room type.'));
                    }

                    $this->failWhenRepeated($attribute, $value, 'room_type_id', $fail, __('Each room type can be sent once for a plan.'));
                },
            ],
            'plans.*.room_types.*.days' => ['nullable', 'array', 'max:7'],
            'plans.*.room_types.*.days.*.weekday' => [
                'required', 'integer', 'between:1,7',
                fn (string $attribute, mixed $value, Closure $fail) => $this->failWhenRepeated($attribute, $value, 'weekday', $fail, __('Each weekday can be sent once.')),
            ],
            'plans.*.room_types.*.days.*.amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'plans.*.room_types.*.days.*.occupancy' => ['nullable', 'array'],
            'plans.*.room_types.*.days.*.occupancy.*.adults' => [
                'required', 'integer', 'min:1', 'max:50',
                function (string $attribute, mixed $value, Closure $fail) use ($maxAdults): void {
                    $this->failWhenRepeated($attribute, $value, 'adults', $fail, __('Each adult count can be set once.'));

                    $segments = explode('.', $attribute);
                    $roomTypeId = $this->input('plans.'.$segments[1].'.room_types.'.$segments[3].'.room_type_id');
                    $limit = is_numeric($roomTypeId) ? (int) ($maxAdults[(int) $roomTypeId] ?? 0) : 0;

                    if (is_numeric($value) && (int) $value > $limit) {
                        $fail(__('That is more adults than the room type sleeps.'));
                    }
                },
            ],
            'plans.*.room_types.*.days.*.occupancy.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'restrictions' => ['nullable', 'array'],
            'restrictions.min_stay' => ['nullable', 'integer', 'min:1', 'max:365'],
            'restrictions.max_stay' => [
                'nullable', 'integer', 'min:1', 'max:365',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $min = $this->input('restrictions.min_stay');

                    if ($value !== null && is_numeric($value) && is_numeric($min) && (int) $value < (int) $min) {
                        $fail(__('The max stay cannot be below the min stay.'));
                    }
                },
            ],
            'restrictions.closed_to_arrival' => ['boolean'],
            'restrictions.closed_to_departure' => ['boolean'],
            'restrictions.stop_sell' => ['boolean'],
        ];
    }

    /**
     * @return list<array{rate_plan_id: int, room_types: list<array{room_type_id: int, days: array<int, array{amount: string|null, hours: list<array{hours: int, amount: string}>, occupancy: list<array{adults: int, amount: string}>}>}>}>
     */
    public function plans(): array
    {
        /** @var list<array<string, mixed>> $validated */
        $validated = array_values($this->validated('plans'));

        return array_map(static fn (array $plan): array => [
            'rate_plan_id' => (int) $plan['rate_plan_id'],
            'room_types' => array_map(static function (array $roomType): array {
                $days = [];

                foreach ($roomType['days'] ?? [] as $day) {
                    if (! array_key_exists('amount', $day) || $day['amount'] === null || $day['amount'] === '') {
                        continue;
                    }

                    $days[(int) $day['weekday']] = [
                        'amount' => (string) $day['amount'],
                        'hours' => [],
                        'occupancy' => array_map(
                            static fn (array $price): array => ['adults' => (int) $price['adults'], 'amount' => (string) $price['amount']],
                            array_values($day['occupancy'] ?? []),
                        ),
                    ];
                }

                return ['room_type_id' => (int) $roomType['room_type_id'], 'days' => $days];
            }, array_values($plan['room_types'])),
        ], $validated);
    }

    public function toRestrictionsData(): RateRestrictionsData
    {
        $restrictions = $this->input('restrictions');

        if (! is_array($restrictions)) {
            return new RateRestrictionsData;
        }

        return new RateRestrictionsData(
            minStay: array_key_exists('min_stay', $restrictions) ? $this->nullableInt($restrictions['min_stay']) : new Optional,
            maxStay: array_key_exists('max_stay', $restrictions) ? $this->nullableInt($restrictions['max_stay']) : new Optional,
            closedToArrival: array_key_exists('closed_to_arrival', $restrictions) ? (bool) $restrictions['closed_to_arrival'] : new Optional,
            closedToDeparture: array_key_exists('closed_to_departure', $restrictions) ? (bool) $restrictions['closed_to_departure'] : new Optional,
            stopSell: array_key_exists('stop_sell', $restrictions) ? (bool) $restrictions['stop_sell'] : new Optional,
        );
    }

    private function failWhenRepeated(string $attribute, mixed $value, string $key, Closure $fail, string $message): void
    {
        $segments = explode('.', $attribute);
        $siblings = $this->input(implode('.', array_slice($segments, 0, -2)));

        if (
            is_array($siblings)
            && count(array_filter($siblings, static fn (mixed $sibling): bool => is_array($sibling) && ($sibling[$key] ?? null) == $value)) > 1
        ) {
            $fail($message);
        }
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
