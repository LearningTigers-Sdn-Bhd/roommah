<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportRow;
use App\Models\Reservations\ReservationUnit;
use App\Services\Reservations\ReservationMoney;
use Brick\Math\BigDecimal;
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
     * @return iterable<TRow>
     */
    public function rows(Builder $query, ?array $rowKeys, Closure $labelsFor, Closure $makeRow): iterable
    {
        $batches = $query
            ->when($rowKeys !== null, static fn (Builder $q) => $q->whereIn('reservation_units.id', $rowKeys))
            ->with([
                'reservation.booker', 'reservation.company', 'reservation.bookingSource', 'reservation.remarks',
                'reservation.creator', 'reservation.salesPerson', 'reservation.marketSegment',
                'roomType', 'guests.guest', 'dayUse', 'ratePlan',
            ])
            ->withCount('nights')
            ->withSum('nights', 'amount')
            ->lazy(250)->chunk(250);

        foreach ($batches as $units) {
            $labels = $labelsFor(array_values(array_map(intval(...), $units->pluck('id')->all())));
            $figures = $this->money->forReservations(
                (int) $units->first()?->property_id,
                array_values(array_map(intval(...), $units->pluck('reservation_id')->unique()->all())),
            );

            foreach ($units as $unit) {
                yield $makeRow($unit, $labels[$unit->id] ?? null, [
                    'total' => $figures[$unit->reservation_id]['charged'] ?? '0.00',
                    'paid' => $figures[$unit->reservation_id]['paid'] ?? '0.00',
                    'billed' => $figures[$unit->reservation_id]['billed'] ?? '0.00',
                    'balance' => $figures[$unit->reservation_id]['balance'] ?? '0.00',
                ]);
            }
        }
    }

    /**
     * The sums of nights, adults and children, and the total, paid, billed and balance of each reservation once.
     *
     * @param  iterable<ReportRow>  $rows
     * @return array{nights: int, adults: int, children: int, total: string, paid: string, billed: string, balance: string}
     */
    public function totalFigures(iterable $rows): array
    {
        $seen = [];
        $counts = ['nights' => 0, 'adults' => 0, 'children' => 0];
        $money = array_fill_keys(['total', 'paid', 'billed', 'balance'], BigDecimal::zero());

        foreach ($rows as $row) {
            $values = $row->values();
            foreach ($counts as $key => $count) {
                $counts[$key] = $count + (int) ($values[$key] ?? 0);
            }

            $reservation = (string) ($values['reservation'] ?? $row->key);
            if (isset($seen[$reservation])) {
                continue;
            }

            $seen[$reservation] = true;
            foreach ($money as $key => $amount) {
                $money[$key] = $amount->plus((string) ($values[$key] ?? '0'));
            }
        }

        return [
            ...$counts,
            ...array_map(static fn (BigDecimal $value): string => Money::format($value), $money),
        ];
    }
}
