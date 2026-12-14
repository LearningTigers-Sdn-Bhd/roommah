<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use Carbon\CarbonImmutable;

/**
 * The items housekeeping puts in each room on one date: add-ons of charge items marked "Show to housekeeping", such as
 * an extra bed. An item is in the room on the nights it covers: its own date for a nightly row with a date, else every
 * night of the stay. On the date it is Set up (first night), In room, or Remove (the day after its last night). Only
 * units that hold a room count; cancelled and no-show units do not.
 */
final class HousekeepingItemsReport extends AbstractReport implements HasTotals
{
    public function __construct(private UnitRoomLabels $roomLabels) {}

    public function key(): ReportKey
    {
        return ReportKey::HousekeepingItems;
    }

    public function label(): string
    {
        return __('Housekeeping items');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::FrontDesk;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Portrait;
    }

    public function maxRangeDays(): ?int
    {
        return null;
    }

    public function defaultSort(): string
    {
        return 'room';
    }

    /** @return list<ReportColumn> */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('room', __('Room'), ColumnAlign::Left),
            new ReportColumn('guest', __('Guest'), ColumnAlign::Left),
            new ReportColumn('pax', __('Pax'), ColumnAlign::Right),
            new ReportColumn('item', __('Item'), ColumnAlign::Left),
            new ReportColumn('quantity', __('Quantity'), ColumnAlign::Right),
            new ReportColumn('action', __('Action'), ColumnAlign::Left),
            new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('departure', __('Departure'), ColumnAlign::Left, defaultVisible: false),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  `{unit id}:{charge item id}` keys.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $today = CarbonImmutable::parse($filters->from)->toDateString();
        $yesterday = CarbonImmutable::parse($filters->from)->subDay()->toDateString();
        $wanted = $rowKeys === null ? null : array_flip(array_map(strval(...), $rowKeys));
        $hasItem = static fn ($items) => $items->where('housekeeping_item', true);

        $units = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->whereIn('status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->where('stay_type', StayType::Overnight->value)
            ->where('arrival_date', '<=', $today)
            ->where('departure_date', '>=', $today)
            ->whereHas('addOns.chargeItem', $hasItem)
            ->with([
                'reservation.booker',
                'roomType:id,name',
                'guests.guest',
                'addOns' => static fn ($addOns) => $addOns->whereHas('chargeItem', $hasItem)->with('chargeItem'),
            ])
            ->orderBy('id')
            ->get();

        $unitIds = array_values(array_map(intval(...), $units->modelKeys()));
        $roomsToday = $this->roomLabels->forUnitsOn($unitIds, $today);
        $lastRooms = $this->roomLabels->forUnits($unitIds, UnitRoomLabels::LAST);
        $rows = [];

        foreach ($units as $unit) {
            foreach ($unit->addOns->groupBy('charge_item_id') as $itemId => $addOns) {
                $key = $unit->id.':'.$itemId;
                $nights = $this->nights($addOns->values()->all(), $unit);
                $action = match (true) {
                    isset($nights[$today]) && ! isset($nights[$yesterday]) => $this->setUp(),
                    isset($nights[$today]) => $this->inRoom(),
                    isset($nights[$yesterday]) => $this->remove(),
                    default => null,
                };

                if ($action === null || ($wanted !== null && ! isset($wanted[$key]))) {
                    continue;
                }

                $primary = $unit->guests->firstWhere('is_primary', true) ?? $unit->guests->first();
                $guest = $primary === null ? $unit->reservation->booker : $primary->guest;
                $values = [
                    'room' => $roomsToday[$unit->id] ?? $lastRooms[$unit->id] ?? $unit->roomType->name,
                    'guest' => $guest->full_name,
                    'pax' => $unit->adults + $unit->children,
                    'item' => $addOns->first()->chargeItem->name,
                    'quantity' => $nights[$today] ?? $nights[$yesterday],
                    'action' => $action,
                    'arrival' => $unit->arrival_date->toDateString(),
                    'departure' => $unit->departure_date->toDateString(),
                ];
                $rows[] = new ArrayReportRow($key, array_map(strval(...), $values), $values);
            }
        }

        return $rows;
    }

    /** @param list<ReportRow> $rows */
    public function totals(array $rows): ReportTotals
    {
        return new ReportTotals([
            'room' => null,
            'guest' => null,
            'pax' => null,
            'item' => null,
            'quantity' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['quantity'], $rows)),
            'action' => null,
            'arrival' => null,
            'departure' => null,
        ]);
    }

    /**
     * The quantity in the room on each night (`Y-m-d`) the add-on rows cover.
     *
     * @param  array<int, UnitAddOn>  $addOns
     * @return array<string, int>
     */
    private function nights(array $addOns, ReservationUnit $unit): array
    {
        $nights = [];

        foreach ($addOns as $addOn) {
            $nightly = in_array($addOn->chargeItem->charging_unit, [ChargingUnit::PerNight, ChargingUnit::PerGuestNight], true);
            $dates = $nightly && $addOn->service_date !== null
                ? [$addOn->service_date->toDateString()]
                : $this->stayNights($unit);

            foreach ($dates as $date) {
                $nights[$date] = ($nights[$date] ?? 0) + $addOn->quantity;
            }
        }

        return $nights;
    }

    private function setUp(): string
    {
        return __('Set up');
    }

    private function inRoom(): string
    {
        return __('In room');
    }

    private function remove(): string
    {
        return __('Remove');
    }

    /** @return list<string> */
    private function stayNights(ReservationUnit $unit): array
    {
        $nights = [];

        for ($night = CarbonImmutable::parse($unit->arrival_date); $night->lt($unit->departure_date); $night = $night->addDay()) {
            $nights[] = $night->toDateString();
        }

        return $nights;
    }
}
