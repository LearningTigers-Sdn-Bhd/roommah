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
use App\Services\Rates\DailyRateChanges;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class SaveRates
{
    public function __construct(
        private UpsertRates $upsertRates,
        private DailyRateChanges $dailyChanges,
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
        ?Closure $collectEvents = null,
    ): int {
        $columns = $restrictions->columns();

        return DB::transaction(function () use ($actor, $ratePlan, $from, $to, $roomTypes, $columns, $collectEvents): int {
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);
            $first = Date::parse($from)->startOfDay();
            $last = Date::parse($to)->startOfDay();

            $this->assertEditable($locked, $first, $last, $columns);
            $roomTypeIds = array_values(array_unique(array_column($roomTypes, 'room_type_id')));
            $linkedRooms = $this->linkedRooms($locked, $roomTypeIds);
            $existing = Rate::query()
                ->where('property_id', $locked->property_id)
                ->where('rate_plan_id', $locked->id)
                ->whereIn('room_type_id', $roomTypeIds)
                ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
                ->lockForUpdate()
                ->get()
                ->keyBy(static fn (Rate $rate): string => $rate->room_type_id.'|'.$rate->date->toDateString());

            [$rows, $occupancy, $hours, $changed] = $this->dailyChanges->build($locked, $roomTypes, $linkedRooms, $existing, $first, $last, $columns);
            $written = ($this->upsertRates)(
                $locked->property_id,
                $locked->id,
                $rows,
                $occupancy,
                $hours,
                $locked->day_use_min_hours,
                $locked->day_use_max_hours,
                $collectEvents,
            );

            if ($written > 0) {
                $names = array_map(static fn (int $id): string => $linkedRooms->get($id)->name, $roomTypeIds);
                $this->logChanges($actor, $locked, $first, $last, $roomTypeIds, $names, $written, $occupancy !== [] || $hours !== [], $changed);
            }

            return $written;
        });
    }

    /** @param array<string, mixed> $columns */
    private function assertEditable(RatePlan $locked, CarbonImmutable $first, CarbonImmutable $last, array $columns): void
    {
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

    }

    /**
     * @param  list<int>  $roomTypeIds
     * @return Collection<int, RoomType>
     */
    private function linkedRooms(RatePlan $locked, array $roomTypeIds): Collection
    {
        $linkedRooms = $locked->roomTypes()
            ->where('room_types.property_id', $locked->property_id)
            ->whereNull('room_types.archived_at')
            ->get(['room_types.id', 'room_types.name', 'room_types.max_adults'])
            ->keyBy('id');

        if ($roomTypeIds === [] || array_diff($roomTypeIds, $linkedRooms->keys()->all()) !== []) {
            throw ActionRefused::because(__('This rate plan does not sell one of the chosen room types.'), 'room_type_not_linked');
        }

        return $linkedRooms;
    }

    /**
     * @param  list<int>  $roomTypeIds
     * @param  list<string>  $roomTypeNames
     * @param  array{min_stay?: int|null, max_stay?: int|null, closed_to_arrival?: bool, closed_to_departure?: bool, stop_sell?: bool}  $changedRestrictions
     */
    private function logChanges(User $actor, RatePlan $locked, CarbonImmutable $first, CarbonImmutable $last, array $roomTypeIds, array $roomTypeNames, int $written, bool $pricesSent, array $changedRestrictions): void
    {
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
