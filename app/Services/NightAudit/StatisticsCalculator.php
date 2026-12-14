<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class StatisticsCalculator
{
    public function __construct(private AvailabilityService $availability) {}

    /** @return array{totals:array<string,int|string>,roomTypes:array<int,array{available:int,sold:int}>} */
    public function forDate(Property $property, CarbonImmutable $date, string $roomRevenue, string $dayRevenue): array
    {
        $types = RoomType::query()->where('property_id', $property->id)->get();
        $supply = $this->availability->nightsForRoomTypes($types, $date, $date->addDay());
        $nights = $this->sold($property->id, $date->toDateString());
        $rows = [];
        $totals = ['rooms_available' => 0, 'beds_available' => 0, 'rooms_sold' => 0, 'beds_sold' => 0, 'complimentary_sold' => 0];
        foreach ($types as $type) {
            $night = $supply[$type->id][0];
            $prefix = $type->sell_unit === SellUnit::Bed ? 'beds_' : 'rooms_';
            $available = $night->total - $night->blocked;
            $sold = count($nights[$type->id] ?? []);
            $totals[$prefix.'available'] += $available;
            $totals[$prefix.'sold'] += $sold;
            $totals['complimentary_sold'] += count(array_filter($nights[$type->id] ?? []));
            $rows[$type->id] = ['available' => $available, 'sold' => $sold];
        }

        $sold = $totals['rooms_sold'] + $totals['beds_sold'];
        $available = $totals['rooms_available'] + $totals['beds_available'];
        $money = BigDecimal::of($roomRevenue);
        $totals += [
            'occupancy' => $this->divide(BigDecimal::of($sold)->multipliedBy(100), $available),
            'adr' => $this->divide($money, $sold - $totals['complimentary_sold']),
            'revpar' => $this->divide($money, $available),
            'room_revenue' => $roomRevenue,
            'day_use_revenue' => $dayRevenue,
        ];
        $totals += $this->guests($property->id, $date->toDateString());
        $totals += $this->events($property->id, $date->toDateString());

        return ['totals' => $totals, 'roomTypes' => $rows];
    }

    private function divide(BigDecimal $value, int $count): string
    {
        return $count === 0 ? '0.00' : (string) $value->dividedBy($count, 2, RoundingMode::HalfUp);
    }

    /** @return array<int,array<string,bool>> Actual inventory id to complimentary status per type. */
    private function sold(int $propertyId, string $day): array
    {
        $nights = DB::table('unit_nights as n')
            ->join('reservation_units as u', 'u.id', '=', 'n.reservation_unit_id')
            ->leftJoin('beds as b', 'n.bed_id', '=', 'b.id')
            ->join('rooms as r', 'r.id', '=', DB::raw('COALESCE(b.room_id,n.room_id)'))
            ->join('rate_plans as p', 'p.id', '=', 'n.rate_plan_id')
            ->where('u.property_id', $propertyId)->where('r.property_id', $propertyId)->where('p.property_id', $propertyId)
            ->where('n.date', $day)->where('u.stay_type', StayType::Overnight->value)
            ->whereIn('u.status', [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])
            ->get(['r.room_type_id', 'r.id', 'n.bed_id', 'p.is_complimentary']);

        $byType = [];
        foreach ($nights as $night) {
            $type = (int) $night->room_type_id;
            $key = $night->bed_id === null ? 'room:'.$night->id : 'bed:'.$night->bed_id;
            $byType[$type][$key] = ($byType[$type][$key] ?? true) && $night->is_complimentary;
        }

        return $byType;
    }

    /** @return array<string,int> */
    private function guests(int $propertyId, string $day): array
    {
        $units = DB::table('reservation_units')->where('property_id', $propertyId);
        $guests = (clone $units)->where('status', UnitStatus::CheckedIn->value)
            ->selectRaw('SUM(adults) adults, SUM(children) children')->first();
        $adults = (int) ($guests->adults ?? 0);
        $children = (int) ($guests->children ?? 0);
        $dayUse = $units->join('unit_day_uses as d', 'd.reservation_unit_id', '=', 'reservation_units.id')
            ->where('stay_type', StayType::DayUse->value)->where('arrival_date', $day)
            ->whereIn('status', [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])->whereNull('d.released_at')->count();

        return ['in_house_adults' => $adults, 'in_house_children' => $children, 'in_house_guests' => $adults + $children, 'day_use_sold' => $dayUse];
    }

    /** @return array<string,int> */
    private function events(int $propertyId, string $day): array
    {
        $actions = [
            'reservation.unit_checked_in' => ['arrivals', true],
            'reservation.unit_check_in_undone' => ['arrivals', false],
            'reservation.unit_checked_out' => ['departures', true],
            'reservation.unit_checked_out_as_day_use' => ['departures', true],
            'reservation.unit_check_out_undone' => ['departures', false],
            'reservation.unit_no_show' => ['no_shows', true],
            'reservation.unit_reinstated' => ['no_shows', false],
        ];
        $events = Activity::query()->where('property_id', $propertyId)
            ->where('properties->business_date', $day)->whereIn('event', array_keys($actions))
            ->orderBy('id')->get(['event', 'properties']);
        $units = ['arrivals' => [], 'departures' => [], 'no_shows' => []];
        foreach ($events as $event) {
            $id = $event->properties['reservation_unit_id'] ?? null;
            if ($id !== null && isset($actions[$event->event])) {
                [$key,$count] = $actions[$event->event];
                $units[$key][$id] = $count;
            }
        }

        return array_map(fn (array $group): int => count(array_filter($group)), $units);
    }
}
