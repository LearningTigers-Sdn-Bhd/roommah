<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportRow;
use App\Models\Reservations\ReservationUnit;
use App\Services\Reservations\ReservationMoney;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * The shared part of the reports that list reservation units (Arrivals, Departures, In-house, Checked out): it keeps
 * the row keys asked for, eager-loads the guest, company and room data, and looks up the reservation money with one
 * query. Total is the posted charge of the whole reservation, Paid is real money and Billed is what was settled to the
 * city ledger. It also works out the shared figures of their total rows, counting each reservation once.
 */
final class UnitReportRows
{
    public function __construct(private ReservationMoney $money) {}

    /**
     * @template TRow of ReportRow
     *
     * @param  Builder<ReservationUnit>  $query
     * @param  list<int|string>|null  $rowKeys
     * @param  Closure(list<int>): array<int, string>  $labelsFor  The room or bed label by unit id.
     * @param  Closure(ReservationUnit, ?string, array{total: string, paid: string, billed: string, balance: string}): TRow  $makeRow
     * @return list<TRow>
     */
    public function rows(Builder $query, ?array $rowKeys, Closure $labelsFor, Closure $makeRow): array
    {
        $units = $query
            ->when($rowKeys !== null, static fn (Builder $q) => $q->whereIn('reservation_units.id', $rowKeys))
            ->with([
                'reservation.booker', 'reservation.company', 'reservation.bookingSource', 'reservation.remarks',
                'reservation.creator', 'reservation.salesPerson', 'reservation.marketSegment',
                'roomType', 'guests.guest', 'dayUse', 'ratePlan',
            ])
            ->withCount('nights')
            ->withSum('nights', 'amount')
            ->get();

        $labels = $labelsFor(array_values(array_map(intval(...), $units->pluck('id')->all())));
        $figures = $this->money->forReservations(
            (int) $units->first()?->property_id,
            array_values(array_map(intval(...), $units->pluck('reservation_id')->unique()->all())),
        );

        return array_values($units->map(static fn (ReservationUnit $unit): mixed => $makeRow($unit, $labels[$unit->id] ?? null, [
            'total' => $figures[$unit->reservation_id]['charged'] ?? '0.00',
            'paid' => $figures[$unit->reservation_id]['paid'] ?? '0.00',
            'billed' => $figures[$unit->reservation_id]['billed'] ?? '0.00',
            'balance' => $figures[$unit->reservation_id]['balance'] ?? '0.00',
        ]))->all());
    }

    /**
     * The sums of nights, adults and children, and the total, paid, billed and balance of each reservation once.
     *
     * @param  list<ReportRow>  $rows
     * @return array{nights: int, adults: int, children: int, total: string, paid: string, billed: string, balance: string}
     */
    public function totalFigures(array $rows): array
    {
        return [
            'nights' => array_sum(array_map(static fn (ReportRow $row): int => (int) ($row->values()['nights'] ?? 0), $rows)),
            'adults' => array_sum(array_map(static fn (ReportRow $row): int => (int) ($row->values()['adults'] ?? 0), $rows)),
            'children' => array_sum(array_map(static fn (ReportRow $row): int => (int) ($row->values()['children'] ?? 0), $rows)),
            ...$this->moneyTotals($rows),
        ];
    }

    /**
     * The total, paid, billed and balance of each reservation in the rows, counted once. Every unit row shows the
     * figures of its whole reservation, so a reservation with three units would count three times if added row by row.
     *
     * @param  list<ReportRow>  $rows
     * @return array{total: string, paid: string, billed: string, balance: string}
     */
    public function moneyTotals(array $rows): array
    {
        $reservations = [];

        foreach ($rows as $row) {
            $reservations[(string) ($row->values()['reservation'] ?? $row->key)] = $row->values();
        }

        $sum = static fn (string $field): string => (string) array_reduce(
            $reservations,
            static fn (BigDecimal $sum, array $values): BigDecimal => $sum->plus((string) ($values[$field] ?? '0')),
            BigDecimal::zero(),
        )->toScale(2, RoundingMode::HalfUp);

        return [
            'total' => $sum('total'),
            'paid' => $sum('paid'),
            'billed' => $sum('billed'),
            'balance' => $sum('balance'),
        ];
    }
}
