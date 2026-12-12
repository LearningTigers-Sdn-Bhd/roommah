<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Data\Rates\RateRestrictionsData;
use App\Enums\Rates\PricingBasis;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use LogicException;
use Spatie\LaravelData\Optional;

final class SaveRatesRequest extends FormRequest
{
    public const int MAX_DAYS = 731;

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
        $linkedIds = $ratePlan->roomTypes()
            ->where('room_types.property_id', $ratePlan->property_id)
            ->whereNull('room_types.archived_at')
            ->pluck('room_types.id')
            ->all();
        $maxAdults = RoomType::query()
            ->where('property_id', $ratePlan->property_id)
            ->whereIn('id', $linkedIds)
            ->pluck('max_adults', 'id');

        $isDayUse = $ratePlan->pricing_basis === PricingBasis::DayUse;
        $isDerived = $ratePlan->parent_rate_plan_id !== null;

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
            'room_types' => ['required', 'array', 'min:1'],
            'room_types.*.room_type_id' => [
                'bail', 'required', 'integer', 'min:1', 'max:999999999999999999', 'distinct',
                function (string $attribute, mixed $value, Closure $fail) use ($linkedIds): void {
                    if (! in_array((int) $value, $linkedIds, true)) {
                        $fail(__('This rate plan does not sell that room type.'));
                    }
                },
            ],
            'room_types.*.days' => ['nullable', 'array', 'max:7'],
            'room_types.*.days.*.weekday' => [
                'required', 'integer', 'between:1,7',
                fn (string $attribute, mixed $value, Closure $fail) => $this->failWhenRepeated($attribute, $value, 'weekday', $fail, __('Each weekday can be sent once.')),
            ],
            'room_types.*.days.*.amount' => [($isDayUse || $isDerived) ? 'prohibited' : 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'room_types.*.days.*.hours' => [$isDayUse ? 'nullable' : 'prohibited', 'array'],
            'room_types.*.days.*.hours.*.hours' => [
                'required', 'integer', 'between:'.($ratePlan->day_use_min_hours ?? 1).','.($ratePlan->day_use_max_hours ?? 24),
                fn (string $attribute, mixed $value, Closure $fail) => $this->failWhenRepeated($attribute, $value, 'hours', $fail, __('Each hour count can be set once.')),
            ],
            'room_types.*.days.*.hours.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'room_types.*.days.*.occupancy' => [($isDayUse || $isDerived) ? 'prohibited' : 'nullable', 'array'],
            'room_types.*.days.*.occupancy.*.adults' => [
                'required', 'integer', 'min:1', 'max:50',
                function (string $attribute, mixed $value, Closure $fail) use ($maxAdults): void {
                    $this->failWhenRepeated($attribute, $value, 'adults', $fail, __('Each adult count can be set once.'));

                    $roomTypeId = $this->input('room_types.'.explode('.', $attribute)[1].'.room_type_id');
                    $limit = is_numeric($roomTypeId) ? (int) ($maxAdults[(int) $roomTypeId] ?? 0) : 0;

                    if (is_numeric($value) && (int) $value > $limit) {
                        $fail(__('That is more adults than the room type sleeps.'));
                    }
                },
            ],
            'room_types.*.days.*.occupancy.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'restrictions' => ['nullable', 'array'],
            'restrictions.min_stay' => [$isDayUse ? 'prohibited' : 'nullable', 'integer', 'min:1', 'max:365'],
            'restrictions.max_stay' => [
                $isDayUse ? 'prohibited' : 'nullable', 'integer', 'min:1', 'max:365',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $min = $this->input('restrictions.min_stay');

                    if ($value !== null && is_numeric($value) && is_numeric($min) && (int) $value < (int) $min) {
                        $fail(__('The max stay cannot be below the min stay.'));
                    }
                },
            ],
            'restrictions.closed_to_arrival' => [$isDayUse ? 'prohibited' : 'boolean'],
            'restrictions.closed_to_departure' => [$isDayUse ? 'prohibited' : 'boolean'],
            'restrictions.stop_sell' => ['boolean'],
        ];
    }

    /**
     * @return list<array{room_type_id: int, days: array<int, array{amount: string|null, hours: list<array{hours: int, amount: string}>, occupancy: list<array{adults: int, amount: string}>}>}>
     */
    public function roomTypes(): array
    {
        /** @var list<array<string, mixed>> $validatedRoomTypes */
        $validatedRoomTypes = array_values($this->validated('room_types'));

        return array_map(static function (array $roomType): array {
            $days = [];

            foreach ($roomType['days'] ?? [] as $day) {
                $hours = array_map(
                    static fn (array $price): array => ['hours' => (int) $price['hours'], 'amount' => (string) $price['amount']],
                    array_values($day['hours'] ?? []),
                );

                if ($hours !== []) {
                    $days[(int) $day['weekday']] = ['amount' => null, 'hours' => $hours, 'occupancy' => []];

                    continue;
                }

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
        }, $validatedRoomTypes);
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

    private function ratePlan(): RatePlan
    {
        $ratePlan = $this->route('ratePlan');

        if (! $ratePlan instanceof RatePlan) {
            throw new LogicException('The rate plan route binding is missing.');
        }

        return $ratePlan;
    }
}
