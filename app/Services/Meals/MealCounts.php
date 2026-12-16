<?php

declare(strict_types=1);

namespace App\Services\Meals;

use App\Data\Meals\MealCountRowData;
use App\Data\Meals\MealInclusionData;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Meals;
use App\Features\Transportation;
use App\Models\Meals\MealPeriod;
use App\Models\Property\Property;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use App\Services\Reservations\Contracts\ReservationMeals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;

/**
 * The meals the kitchen must prepare, from the stays that are booked, in house or gone and the meal inclusions of
 * their rate plans. Reads only. Cancelled, no-show and day use stays never count. An early check-out has already moved
 * the departure date, so checked-out stays count up to it.
 */
final class MealCounts implements ReservationMeals
{
    public function __construct(private readonly MealEntitlementResolver $resolver) {}

    /** @return list<MealCountRowData> */
    public function forReservation(Property $property, Reservation $reservation, ?string $arrival, ?string $departure): array
    {
        if ($arrival === null || $departure === null || ! Feature::for($property)->active(Meals::class)) {
            return [];
        }

        return $this->between($property, CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure), $reservation);
    }

    /**
     * One row per date and meal period with guests from `$from` to `$to`, both included, sorted by date then meal
     * start time. Stays and inclusions are loaded once for the whole range.
     *
     * @return list<MealCountRowData>
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to, ?Reservation $reservation = null): array
    {
        $inclusions = RatePlanInclusion::query()
            ->where('property_id', $property->id)
            ->whereNotNull('meal_period_id')
            ->with('mealPeriod')
            ->get()
            ->groupBy('rate_plan_id')
            ->map(fn (Collection $rows): array => $rows
                ->map(fn (RatePlanInclusion $inclusion): MealInclusionData => MealInclusionData::fromInclusion($inclusion))
                ->all());

        if ($inclusions->isEmpty()) {
            return [];
        }

        $units = ReservationUnit::query()
            ->when($reservation !== null, fn ($query) => $query->where('reservation_id', $reservation?->id))
            ->where('property_id', $property->id)
            ->whereIn('rate_plan_id', $inclusions->keys())
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn, UnitStatus::CheckedOut])
            ->where('stay_type', '!=', StayType::DayUse)
            ->whereDate('arrival_date', '<=', $to->toDateString())
            ->whereDate('departure_date', '>=', $from->toDateString())
            ->get(['id', 'rate_plan_id', 'arrival_date', 'departure_date', 'arrival_time', 'departure_time', 'adults', 'children']);

        $boatDirections = Transportation::allows($property, TransportMode::Boat) && $units->isNotEmpty()
            ? UnitTransportLeg::query()->where('property_id', $property->id)->where('mode', TransportMode::Boat)
                ->whereIn('reservation_unit_id', $units->modelKeys())->get(['reservation_unit_id', 'direction'])
                ->groupBy('reservation_unit_id')->map(fn (Collection $legs): array => $legs->pluck('direction')->all())
            : collect();

        $first = $from->toDateString();
        $last = $to->toDateString();

        /** @var array<string, array{date: string, periodId: int, name: string, adults: int, children: int}> $totals */
        $totals = [];

        foreach ($units as $unit) {
            $directions = $boatDirections->get($unit->id, []);
            $entitlements = $this->resolver->resolve(
                CarbonImmutable::parse($unit->arrival_date->toDateString()),
                CarbonImmutable::parse($unit->departure_date->toDateString()),
                $unit->adults + $unit->children,
                $inclusions->get($unit->rate_plan_id, []),
                in_array(TransportDirection::In, $directions, true) ? $unit->arrival_time : null,
                in_array(TransportDirection::Out, $directions, true) ? $unit->departure_time : null,
            );

            foreach ($entitlements as $entitlement) {
                if ($entitlement->date < $first || $entitlement->date > $last) {
                    continue;
                }

                $key = $entitlement->date.'|'.$entitlement->mealPeriodId;
                $total = $totals[$key] ?? ['date' => $entitlement->date, 'periodId' => $entitlement->mealPeriodId, 'name' => $entitlement->mealPeriodName, 'adults' => 0, 'children' => 0];
                $total['adults'] += $unit->adults;
                $total['children'] += $unit->children;
                $totals[$key] = $total;
            }
        }

        $starts = MealPeriod::query()
            ->where('property_id', $property->id)
            ->whereKey(array_unique(array_column($totals, 'periodId')))
            ->pluck('starts_at', 'id');

        return array_values(collect($totals)
            ->sortBy(fn (array $total): array => [$total['date'], (string) $starts->get($total['periodId']), $total['periodId']])
            ->map(fn (array $total): MealCountRowData => new MealCountRowData($total['date'], $total['periodId'], $total['name'], $total['adults'], $total['children']))
            ->all());
    }
}
