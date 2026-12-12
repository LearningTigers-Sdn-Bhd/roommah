<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Data\Rates\RateRestrictionsData;
use App\Enums\Rates\PricingBasis;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class SaveRates
{
    public function __construct(
        private UpsertRates $upsertRates,
    ) {}

    /**
     * Save prices and selling restrictions for a date range, keyed per room type and ISO weekday (1 = Mon .. 7 = Sun).
     *
     * @param  list<array{room_type_id: int, days: array<int, array{amount: string|null, hours?: list<array{hours: int, amount: string}>, occupancy: list<array{adults: int, amount: string}>}>}>  $roomTypes
     */
    public function __invoke(
        User $actor,
        RatePlan $ratePlan,
        string $from,
        string $to,
        array $roomTypes,
        RateRestrictionsData $restrictions = new RateRestrictionsData,
    ): int {
        $columns = $restrictions->columns();

        return DB::transaction(function () use ($actor, $ratePlan, $from, $to, $roomTypes, $columns): int {
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);
            $first = Date::parse($from)->startOfDay();
            $last = Date::parse($to)->startOfDay();

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before editing rates.', ['name' => $locked->name]),
                    'rate_plan_archived',
                );
            }

            if ($last->lt($first)) {
                throw ActionRefused::because(__('The end date must be on or after the start date.'), 'invalid_date_range');
            }

            $isDayUse = $locked->pricing_basis === PricingBasis::DayUse;
            $this->assertRestrictionsAllowed($isDayUse, $columns);

            $roomTypeIds = array_values(array_unique(array_column($roomTypes, 'room_type_id')));
            $linkedRooms = $locked->roomTypes()
                ->where('room_types.property_id', $locked->property_id)
                ->whereNull('room_types.archived_at')
                ->get(['room_types.id', 'room_types.name', 'room_types.max_adults'])
                ->keyBy('id');

            if ($roomTypeIds === [] || array_diff($roomTypeIds, $linkedRooms->keys()->all()) !== []) {
                throw ActionRefused::because(__('This rate plan does not sell one of the chosen room types.'), 'room_type_not_linked');
            }

            $existing = Rate::query()
                ->where('property_id', $locked->property_id)
                ->where('rate_plan_id', $locked->id)
                ->whereIn('room_type_id', $roomTypeIds)
                ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
                ->lockForUpdate()
                ->get()
                ->keyBy(static fn (Rate $rate): string => $rate->room_type_id.'|'.$rate->date->toDateString());

            $rows = [];
            $occupancy = [];
            $hours = [];
            $pricesSent = false;
            $changed = [];

            foreach ($roomTypes as $roomTypeInput) {
                /** @var RoomType $roomType */
                $roomType = $linkedRooms->get($roomTypeInput['room_type_id']);

                for ($date = $first; $date->lte($last); $date = $date->addDay()) {
                    $day = $roomTypeInput['days'][$date->dayOfWeekIso] ?? null;
                    $amount = $day['amount'] ?? null;
                    $dayHours = $day['hours'] ?? [];
                    $dayOccupancy = $day['occupancy'] ?? [];

                    $this->assertDayPayload($locked, $roomType, $isDayUse, $amount, $dayHours, $dayOccupancy);

                    if ($amount === null && $dayHours === [] && $columns === []) {
                        continue;
                    }

                    $pricesSent = $pricesSent || $amount !== null || $dayHours !== [];
                    $key = $roomType->id.'|'.$date->toDateString();
                    $current = $existing->get($key);

                    $row = [
                        'room_type_id' => $roomType->id,
                        'date' => $date->toDateString(),
                        'amount' => $amount === null ? $current?->amount : $this->normalizeMoney($amount),
                        'min_stay' => $current?->min_stay,
                        'max_stay' => $current?->max_stay,
                        'closed_to_arrival' => $current->closed_to_arrival ?? false,
                        'closed_to_departure' => $current->closed_to_departure ?? false,
                        'stop_sell' => $current->stop_sell ?? false,
                    ];

                    foreach ($columns as $column => $value) {
                        if ($row[$column] !== $value) {
                            $changed[$column] = true;
                        }
                    }

                    $row = array_merge($row, $columns);

                    if ($row['min_stay'] !== null && $row['max_stay'] !== null && $row['max_stay'] < $row['min_stay']) {
                        throw ActionRefused::because(
                            __('Max stay cannot be below min stay on :date.', ['date' => $date->toDateString()]),
                            'invalid_stay_limits',
                        );
                    }

                    $rows[] = $row;

                    if ($dayHours !== []) {
                        $hours[$key] = array_map(
                            fn (array $price): array => [
                                'hours' => (int) $price['hours'],
                                'amount' => $this->normalizeMoney($price['amount']),
                            ],
                            $dayHours,
                        );
                    }

                    if ($amount !== null) {
                        $occupancy[$key] = array_map(
                            fn (array $price): array => [
                                'adults' => (int) $price['adults'],
                                'amount' => $this->normalizeMoney($price['amount']),
                            ],
                            $dayOccupancy,
                        );
                    }
                }
            }

            $written = ($this->upsertRates)(
                $locked->property_id,
                $locked->id,
                $rows,
                $occupancy,
                $hours,
                $locked->day_use_min_hours,
                $locked->day_use_max_hours,
            );

            if ($written > 0) {
                $changedRestrictions = array_intersect_key($columns, $changed);
                $roomTypeNames = array_map(
                    static fn (int $id): string => $linkedRooms->get($id)->name,
                    $roomTypeIds,
                );

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('rates.updated')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'from' => $first->toDateString(),
                        'to' => $last->toDateString(),
                        'room_type_ids' => $roomTypeIds,
                        'dates' => $written,
                        'prices' => $pricesSent,
                        'restrictions' => $changedRestrictions,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log($this->description($pricesSent, $changedRestrictions, $first, $last, $roomTypeNames));
            }

            return $written;
        });
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function assertRestrictionsAllowed(bool $isDayUse, array $columns): void
    {
        if (! $isDayUse) {
            return;
        }

        $disallowed = array_diff(array_keys($columns), ['stop_sell']);

        if ($disallowed !== []) {
            throw ActionRefused::because(__('Only stop sell applies to a Day use plan.'), 'day_use_restriction_not_allowed');
        }
    }

    /**
     * @param  list<array{hours: int, amount: string}>  $dayHours
     * @param  list<array{adults: int, amount: string}>  $dayOccupancy
     */
    private function assertDayPayload(
        RatePlan $plan,
        RoomType $roomType,
        bool $isDayUse,
        ?string $amount,
        array $dayHours,
        array $dayOccupancy,
    ): void {
        if ($isDayUse) {
            if ($amount !== null || $dayOccupancy !== []) {
                throw ActionRefused::because(__('Day use plans take hour prices, not nightly amounts.'), 'day_use_amount_not_allowed');
            }

            foreach ($dayHours as $price) {
                if ($price['hours'] < ($plan->day_use_min_hours ?? 1) || $price['hours'] > ($plan->day_use_max_hours ?? 24)) {
                    throw ActionRefused::because(__('Hour count is outside the Day use plan range.'), 'invalid_hour_count');
                }
            }

            return;
        }

        if ($dayHours !== []) {
            throw ActionRefused::because(__('Only Day use plans take hour prices.'), 'hours_not_allowed');
        }

        if ($amount !== null && $plan->parent_rate_plan_id !== null) {
            throw ActionRefused::because(
                __('Derived rate plans follow their parent price. Edit restrictions only.'),
                'derived_plan_price_readonly',
            );
        }

        foreach ($dayOccupancy as $price) {
            if ($price['adults'] < 1 || $price['adults'] > $roomType->max_adults) {
                throw ActionRefused::because(__('Occupancy adult count exceeds what the room type sleeps.'), 'invalid_occupancy_adults');
            }
        }
    }

    private function normalizeMoney(string $value): string
    {
        $decimal = BigDecimal::of($value);

        if ($decimal->isNegative()) {
            throw ActionRefused::because(__('Prices cannot be negative.'), 'negative_price');
        }

        return $decimal->toScale(2, RoundingMode::HalfUp)->__toString();
    }

    /**
     * @param  array{min_stay?: int|null, max_stay?: int|null, closed_to_arrival?: bool, closed_to_departure?: bool, stop_sell?: bool}  $columns
     * @param  list<string>  $roomTypeNames
     */
    private function description(bool $pricesSent, array $columns, CarbonImmutable $first, CarbonImmutable $last, array $roomTypeNames): string
    {
        $changes = $pricesSent ? ['prices'] : [];

        foreach ($columns as $column => $value) {
            $label = str_replace('_', ' ', $column);
            $changes[] = match (true) {
                is_bool($value) => $label.($value ? ' on' : ' off'),
                $value === null => $label.' cleared',
                default => $label.' '.$value,
            };
        }

        $dates = match (true) {
            $first->isSameDay($last) => $first->format('j M Y'),
            $first->isSameMonth($last) => $first->format('j').'–'.$last->format('j M Y'),
            $first->isSameYear($last) => $first->format('j M').' – '.$last->format('j M Y'),
            default => $first->format('j M Y').' – '.$last->format('j M Y'),
        };

        $roomTypes = count($roomTypeNames) === 1 ? $roomTypeNames[0] : count($roomTypeNames).' room types';

        return 'Rates updated: '.($changes === [] ? 'no changes' : implode(', ', $changes)).' · '.$dates.' · '.$roomTypes;
    }
}
