<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\Reservation;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Single money source for reservation list, counts, exports, and pages.
 * Calculates room_total from unit nights/day uses and charged/paid/billed/balance from non-voided folios.
 */
final class ReservationMoney
{
    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public function join(Builder $query, int $propertyId): Builder
    {
        return $query
            ->leftJoinSub($this->totals('property_id', [$propertyId]), 'totals', 'totals.reservation_id', '=', 'reservations.id')
            ->leftJoinSub($this->ledger('property_id', [$propertyId]), 'ledger', 'ledger.reservation_id', '=', 'reservations.id');
    }

    /**
     * @return list<Expression>
     */
    public function columns(): array
    {
        return [
            DB::raw('coalesce(totals.total, 0)::numeric(14, 2) as stay_total'),
            DB::raw('coalesce(ledger.charged, 0)::numeric(14, 2) as charged'),
            DB::raw('coalesce(ledger.paid, 0)::numeric(14, 2) as paid'),
            DB::raw('coalesce(ledger.billed, 0)::numeric(14, 2) as billed'),
            DB::raw('coalesce(ledger.balance, 0)::numeric(14, 2) as balance'),
        ];
    }

    /**
     * @param  list<int>  $reservationIds
     * @return array<int, array{room_total: string, charged: string, paid: string, billed: string, balance: string}>
     */
    public function forReservations(int $propertyId, array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        $rows = Reservation::query()
            ->where('reservations.property_id', $propertyId)
            ->whereIn('reservations.id', $reservationIds)
            ->leftJoinSub($this->totals('reservation_id', $reservationIds), 'totals', 'totals.reservation_id', '=', 'reservations.id')
            ->leftJoinSub($this->ledger('reservation_id', $reservationIds), 'ledger', 'ledger.reservation_id', '=', 'reservations.id')
            ->toBase()
            ->select(['reservations.id', ...$this->columns()])
            ->get()
            ->keyBy('id');

        $figures = [];

        foreach ($reservationIds as $id) {
            $row = $rows->get($id);
            $figures[$id] = [
                'room_total' => (string) ($row->stay_total ?? '0.00'),
                'charged' => (string) ($row->charged ?? '0.00'),
                'paid' => (string) ($row->paid ?? '0.00'),
                'billed' => (string) ($row->billed ?? '0.00'),
                'balance' => (string) ($row->balance ?? '0.00'),
            ];
        }

        return $figures;
    }

    /**
     * @param  'property_id'|'reservation_id'  $column
     * @param  list<int>  $ids
     */
    private function totals(string $column, array $ids): QueryBuilder
    {
        $holding = array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory());

        $nightAmounts = DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->whereIn('reservation_units.'.$column, $ids)
            ->whereIn('reservation_units.status', $holding)
            ->select('reservation_units.reservation_id', 'unit_nights.amount');

        $dayUseAmounts = DB::table('unit_day_uses')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_day_uses.reservation_unit_id')
            ->whereIn('reservation_units.'.$column, $ids)
            ->whereIn('reservation_units.status', $holding)
            ->select('reservation_units.reservation_id', 'unit_day_uses.amount');

        return DB::query()
            ->fromSub($nightAmounts->unionAll($dayUseAmounts), 'amounts')
            ->groupBy('amounts.reservation_id')
            ->selectRaw('amounts.reservation_id, sum(amounts.amount) as total');
    }

    /**
     * @param  'property_id'|'reservation_id'  $column
     * @param  list<int>  $ids
     */
    private function ledger(string $column, array $ids): QueryBuilder
    {
        return DB::table('folios')
            ->leftJoin('folio_lines', 'folio_lines.folio_id', '=', 'folios.id')
            ->leftJoin('transaction_codes', 'transaction_codes.id', '=', 'folio_lines.transaction_code_id')
            ->whereIn('folios.'.$column, $ids)
            ->where('folios.status', '<>', FolioStatus::Voided->value)
            ->groupBy('folios.reservation_id')
            ->selectRaw('folios.reservation_id,
                coalesce(sum(folio_lines.amount) filter (where folio_lines.kind <> ?), 0)::numeric(14, 2) as charged,
                (-coalesce(sum(folio_lines.amount) filter (where folio_lines.kind = ? and transaction_codes.system_key is distinct from ?), 0))::numeric(14, 2) as paid,
                (-coalesce(sum(folio_lines.amount) filter (where folio_lines.kind = ? and transaction_codes.system_key = ?), 0))::numeric(14, 2) as billed,
                coalesce(sum(folio_lines.amount), 0)::numeric(14, 2) as balance', [
                TransactionKind::Payment->value,
                TransactionKind::Payment->value, SystemTransactionCode::DirectBillPayment->value,
                TransactionKind::Payment->value, SystemTransactionCode::DirectBillPayment->value,
            ]);
    }
}
