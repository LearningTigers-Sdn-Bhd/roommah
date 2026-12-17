<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Dashboard;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Operational dashboard stat tiles (arrivals, departures, in-house, tonight 7-night availability,
 * room readiness, today's bookings, and month revenue/nights). Runs a fixed number of grouped queries.
 */
final class DashboardTiles
{
    private const int TONIGHT_NIGHTS = 7;

    public function __construct(
        private AvailabilityService $availability,
        private TodayBookings $todayBookings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forDate(Property $property, CarbonImmutable $businessDate, bool $canViewUnits, bool $canViewReports, bool $canViewGuests = false): array
    {
        return [
            'date' => $businessDate->toDateString(),
            ...($canViewUnits ? $this->stays($property, $businessDate) : ['arrivals' => null, 'departures' => null, 'in_house' => null]),
            'tonight' => $canViewUnits ? $this->tonight($property, $businessDate) : null,
            'room_readiness' => $canViewUnits ? $this->roomReadiness($property, $businessDate) : null,
            'new_bookings' => $canViewUnits ? $this->todayBookings->forDate($property, $businessDate, $canViewGuests) : null,
            'month' => $canViewReports ? $this->month($property, $businessDate) : null,
        ];
    }

    /**
     * @return array{arrivals: array{remaining: int, total: int}, departures: array{remaining: int, total: int}, in_house: int}
     */
    public function stays(Property $property, CarbonImmutable $businessDate): array
    {
        return [
            'arrivals' => $this->unitCount($property, 'arrival_date', $businessDate, UnitStatus::Confirmed),
            'departures' => $this->unitCount($property, 'departure_date', $businessDate, UnitStatus::CheckedIn),
            'in_house' => $this->inHouseCount($property),
        ];
    }

    /**
     * @return array{remaining: int, total: int}
     */
    private function unitCount(Property $property, string $column, CarbonImmutable $date, UnitStatus $remainingStatus): array
    {
        $live = [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];

        $counts = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->whereDate($column, $date->toDateString())
            ->whereIn('status', $live)
            ->selectRaw('status, COUNT(*) as units')
            ->groupBy('status')
            ->pluck('units', 'status');

        return [
            'remaining' => (int) ($counts[$remainingStatus->value] ?? 0),
            'total' => (int) $counts->sum(),
        ];
    }

    private function inHouseCount(Property $property): int
    {
        return ReservationUnit::query()
            ->where('property_id', $property->id)
            ->where('status', UnitStatus::CheckedIn->value)
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function tonight(Property $property, CarbonImmutable $date): array
    {
        $roomTypes = RoomType::query()->where('property_id', $property->id)->active()->ordered()->get();
        $byType = $this->availability->nightsForRoomTypes($roomTypes, $date, $date->addDays(self::TONIGHT_NIGHTS));

        $nights = [];

        for ($i = 0; $i < self::TONIGHT_NIGHTS; $i++) {
            $sold = 0;
            $available = 0;

            foreach ($roomTypes as $roomType) {
                $night = $byType[$roomType->id][$i];
                $sold += $night->booked;
                $available += max(0, $night->total - $night->blocked);
            }

            $nights[] = [
                'date' => $date->addDays($i)->toDateString(),
                'occupancy_percent' => $available > 0 ? round(($sold / $available) * 100, 1) : null,
                'sold' => $sold,
                'available' => $available,
            ];
        }

        $roomsFree = 0;
        $bedsFree = null;
        $types = [];

        foreach ($roomTypes as $roomType) {
            $night = $byType[$roomType->id][0];

            if ($roomType->sell_unit === SellUnit::Bed) {
                $bedsFree = ($bedsFree ?? 0) + $night->available;
            } else {
                $roomsFree += $night->available;
            }

            $types[] = [
                'room_type_id' => $roomType->id,
                'name' => $roomType->name,
                'sell_unit' => $roomType->sell_unit->value,
                'sold' => $night->booked,
                'available' => max(0, $night->total - $night->blocked),
                'free' => $night->available,
            ];
        }

        return [
            'occupancy_percent' => $nights[0]['occupancy_percent'] ?? null,
            'rooms_free' => $roomsFree,
            'beds_free' => $bedsFree,
            'nights' => $nights,
            'by_room_type' => $types,
        ];
    }

    /**
     * Whole-room blocks override underlying housekeeping status so a blocked dirty room is not double-counted.
     *
     * @return array{dirty: int, clean: int, inspected: int, blocked: int}
     */
    private function roomReadiness(Property $property, CarbonImmutable $date): array
    {
        $activeRoomIds = Room::query()->where('property_id', $property->id)->active()->pluck('id')->all();

        if ($activeRoomIds === []) {
            return ['dirty' => 0, 'clean' => 0, 'inspected' => 0, 'blocked' => 0];
        }

        $blockedRoomIds = RoomBlock::query()
            ->where('property_id', $property->id)
            ->open()
            ->whereNull('bed_id')
            ->overlapping($date, $date)
            ->whereIn('room_id', $activeRoomIds)
            ->distinct()
            ->pluck('room_id')
            ->all();

        $unblockedIds = array_values(array_diff($activeRoomIds, $blockedRoomIds));
        $counts = $unblockedIds === []
            ? collect()
            : RoomStatus::query()
                ->whereIn('room_id', $unblockedIds)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

        $dirty = (int) ($counts[HousekeepingStatus::Dirty->value] ?? 0);
        $clean = (int) ($counts[HousekeepingStatus::Clean->value] ?? 0);
        $inspected = (int) ($counts[HousekeepingStatus::Inspected->value] ?? 0);

        return [
            'dirty' => $dirty,
            'clean' => $clean,
            'inspected' => $inspected,
            'blocked' => count($blockedRoomIds),
        ];
    }

    /**
     * @return array{month: string, from: string, to: string, posted_revenue: string, booked_nights: int, booked_amount: string}
     */
    private function month(Property $property, CarbonImmutable $date): array
    {
        $from = $date->startOfMonth();

        // Posted revenue: charges + discounts (excluding Tax and Payment) by posting_date from 1st to business date.
        $postedRaw = FolioLine::query()
            ->where('property_id', $property->id)
            ->whereBetween('posting_date', [$from->toDateString(), $date->toDateString()])
            ->whereNotIn('kind', [TransactionKind::Tax->value, TransactionKind::Payment->value])
            ->sum('amount');

        $posted = (string) BigDecimal::of((string) ($postedRaw ?: '0'))->toScale(2);

        $live = [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];
        $booked = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', $live)
            ->whereBetween('unit_nights.date', [$from->toDateString(), $date->endOfMonth()->toDateString()])
            ->selectRaw('COUNT(*) as nights, COALESCE(SUM(unit_nights.amount), 0) as amount')
            ->first();

        return [
            'month' => $date->translatedFormat('F'),
            'from' => $from->toDateString(),
            'to' => $date->toDateString(),
            'posted_revenue' => $posted,
            'booked_nights' => (int) ($booked?->getAttribute('nights') ?? 0),
            'booked_amount' => (string) BigDecimal::of((string) ($booked?->getAttribute('amount') ?? '0'))->toScale(2),
        ];
    }
}
