<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Enums\Reservations\StayType;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Rooms on books › Changes: every overnight room or bed booked, cancelled, moved to other dates or marked as a no-show
 * in the dates, by the time it happened in the property time zone. New bookings are the units created in the dates; the
 * other changes are read from the activity log the front desk actions write, with their reason. A cancellation or
 * no-show takes the stay away; an amendment adds the difference between the dates and totals the action logged.
 */
final class BookingChangesReport extends AbstractReport implements HasTotals
{
    public function key(): ReportKey
    {
        return ReportKey::BookingChanges;
    }

    public function label(): string
    {
        return __('Booking changes');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Revenue;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): int
    {
        return 366;
    }

    public function defaultSort(): string
    {
        return 'changed_at';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('kind', __('Change'), ColumnAlign::Left),
            new ReportColumn('changed_at', __('Time'), ColumnAlign::Left),
            new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left),
            new ReportColumn('guest', __('Guest'), ColumnAlign::Left),
            new ReportColumn('room', __('Room'), ColumnAlign::Left),
            new ReportColumn('previous_arrival', __('Original check-in'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('previous_departure', __('Original check-out'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('arrival', __('Check-in'), ColumnAlign::Left),
            new ReportColumn('departure', __('Check-out'), ColumnAlign::Left),
            new ReportColumn('nights', __('Nights'), ColumnAlign::Right),
            new ReportColumn('revenue', __('Revenue'), ColumnAlign::Right, money: true),
            new ReportColumn('nights_change', __('Room nights change'), ColumnAlign::Right),
            new ReportColumn('revenue_change', __('Revenue change'), ColumnAlign::Right, money: true),
            new ReportColumn('rate_plan', __('Rate plan'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('group', __('Group'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('source', __('Source'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('booked_by', __('Booked by'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('reason', __('Reason'), ColumnAlign::Left),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));
        $appTimeZone = (string) config('app.timezone');
        $start = CarbonImmutable::parse($filters->from, $timeZone)->startOfDay()->setTimezone($appTimeZone);
        $end = CarbonImmutable::parse($filters->to, $timeZone)->addDay()->startOfDay()->setTimezone($appTimeZone);
        $created = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->where('stay_type', StayType::Overnight->value)
            ->where('created_at', '>=', $start->toDateTimeString())
            ->where('created_at', '<', $end->toDateTimeString())
            ->toBase()
            ->pluck('created_at', 'id');
        $events = Activity::query()
            ->whereIn('event', ['reservation.unit_cancelled', 'reservation.unit_dates_changed', 'reservation.unit_no_show'])
            ->where('property_id', $property->id)
            ->where('created_at', '>=', $start->toDateTimeString())
            ->where('created_at', '<', $end->toDateTimeString())
            ->orderBy('id')
            ->get(['id', 'event', 'properties', 'created_at']);
        $unitIds = array_values(array_unique([...array_keys($created->all()), ...$events->map(static fn (Activity $event): int => (int) $event->properties->get('reservation_unit_id'))->all()]));
        $units = $unitIds === [] ? collect() : ReservationUnit::query()
            ->where('property_id', $property->id)
            ->where('stay_type', StayType::Overnight->value)
            ->whereIn('id', $unitIds)
            ->with(['reservation.booker', 'reservation.creator', 'reservation.bookingSource', 'roomType', 'ratePlan', 'guests.guest'])
            ->withSum('nights', 'amount')
            ->get()
            ->keyBy('id');
        $labels = (new UnitRoomLabels)->forUnits(array_values(array_map(intval(...), $units->keys()->all())));
        $changes = [];

        foreach ($created as $unitId => $createdAt) {
            $unit = $units->get((int) $unitId);

            if ($unit !== null) {
                $changes[] = BookingMovement::newBooking($unit, CarbonImmutable::parse((string) $createdAt, $appTimeZone)->setTimezone($timeZone));
            }
        }

        foreach ($events as $event) {
            $unit = $units->get((int) $event->properties->get('reservation_unit_id'));

            if ($unit !== null) {
                $changes[] = BookingMovement::fromEvent($event, $unit, $event->created_at->toImmutable()->setTimezone($timeZone));
            }
        }

        $wanted = $rowKeys === null ? null : array_map('strval', $rowKeys);
        $rows = [];

        foreach ($changes as $change) {
            if ($wanted !== null && ! in_array($change['key'], $wanted, true)) {
                continue;
            }

            $unit = $units->get($change['unit_id']);
            $rows[] = new ArrayReportRow($change['key'], [
                'kind' => $change['kind'],
                'changed_at' => $change['at']->format('j M Y H:i'),
                'reservation' => $unit->reservation->reference,
                'guest' => $this->guestOf($unit),
                'room' => $labels[$change['unit_id']] ?? '',
                'previous_arrival' => $change['previous_arrival'] === null ? '' : CarbonImmutable::parse($change['previous_arrival'])->format('j M Y'),
                'previous_departure' => $change['previous_departure'] === null ? '' : CarbonImmutable::parse($change['previous_departure'])->format('j M Y'),
                'arrival' => CarbonImmutable::parse($change['arrival'])->format('j M Y'),
                'departure' => CarbonImmutable::parse($change['departure'])->format('j M Y'),
                'nights' => (string) $change['nights'],
                'revenue' => Money::display($change['revenue']),
                'nights_change' => (string) $change['nights_change'],
                'revenue_change' => Money::display($change['revenue_change']),
                'rate_plan' => ($unit->ratePlan->name ?? '').(($unit->ratePlan->is_complimentary ?? false) ? ' · '.__('Complimentary') : ''),
                'group' => (string) ($unit->reservation->group_name ?? ''),
                'source' => $unit->reservation->bookingSource->name ?? '',
                'booked_by' => (string) ($unit->reservation->creator->name ?? ''),
                'reason' => (string) ($change['reason'] ?? ''),
            ], [
                'kind' => $change['kind'],
                'changed_at' => $change['at']->format('Y-m-d H:i'),
                'reservation' => $unit->reservation->reference,
                'guest' => $this->guestOf($unit),
                'room' => $labels[$change['unit_id']] ?? '',
                'previous_arrival' => $change['previous_arrival'] ?? '',
                'previous_departure' => $change['previous_departure'] ?? '',
                'arrival' => $change['arrival'],
                'departure' => $change['departure'],
                'nights' => $change['nights'],
                'revenue' => $change['revenue'],
                'nights_change' => $change['nights_change'],
                'revenue_change' => $change['revenue_change'],
                'rate_plan' => $unit->ratePlan->name ?? '',
                'group' => (string) ($unit->reservation->group_name ?? ''),
                'source' => $unit->reservation->bookingSource->name ?? '',
                'booked_by' => (string) ($unit->reservation->creator->name ?? ''),
                'reason' => (string) ($change['reason'] ?? ''),
            ]);
        }

        return $rows;
    }

    private function guestOf(ReservationUnit $unit): string
    {
        $primary = $unit->guests->firstWhere('is_primary', true);

        return (string) (($primary->guest ?? $unit->reservation->booker)->full_name);
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        return new ReportTotals([
            'kind' => null,
            'changed_at' => null,
            'reservation' => null,
            'guest' => null,
            'room' => null,
            'previous_arrival' => null,
            'previous_departure' => null,
            'arrival' => null,
            'departure' => null,
            'nights' => null,
            'revenue' => null,
            'nights_change' => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()['nights_change'], $rows)),
            'revenue_change' => Money::format(array_reduce(
                $rows,
                static fn (BigDecimal $sum, ReportRow $row): BigDecimal => $sum->plus((string) $row->values()['revenue_change']),
                BigDecimal::zero(),
            )),
            'rate_plan' => null,
            'group' => null,
            'source' => null,
            'booked_by' => null,
            'reason' => null,
        ]);
    }
}
