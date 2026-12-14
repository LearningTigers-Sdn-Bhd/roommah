<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;

/**
 * The shared part of the two folio balance reports: it reads the balances of one date with `FolioBalancesOnDate` and
 * loads the folios with their reservation, payer and units in a fixed number of queries. A unit folio shows its unit's
 * dates and status; a master or third party folio shows the first arrival and last departure of its live units and the
 * reservation status. The guest or payer follows the Folio ledger: the company, else the payer guest, else the booker.
 */
final class FolioReportRows
{
    public function __construct(private FolioBalancesOnDate $balances) {}

    /**
     * @param  bool  $debit  True for the folios that owe, false for the folios in credit.
     * @param  list<int|string>|null  $rowKeys
     * @return list<array{folio_id: int, folio: string, reservation: string, payer: string, arrival: ?string, departure: ?string, status: string, figures: array{charges: string, received: string, refunded: string, security_deposit: string, balance: string}, days: ?int}>
     */
    public function entries(Property $property, ReportFilters $filters, bool $debit, ?array $rowKeys = null): array
    {
        $folioIds = $rowKeys === null ? null : array_map(intval(...), $rowKeys);
        $balances = $this->balances->forDate($property, $filters->from, $debit, $folioIds);

        if ($balances === []) {
            return [];
        }

        $folios = Folio::query()
            ->where('folios.property_id', $property->id)
            ->whereIn('folios.id', array_keys($balances))
            ->with(['reservation.booker', 'reservation.units', 'payerGuest', 'payerCompany'])
            ->get();

        return array_values($folios->map(fn (Folio $folio): array => $this->entry($folio, $balances[$folio->id], $filters->from))->all());
    }

    /**
     * @param  array{charges: string, received: string, refunded: string, security_deposit: string, balance: string}  $figures
     * @return array{folio_id: int, folio: string, reservation: string, payer: string, arrival: ?string, departure: ?string, status: string, figures: array{charges: string, received: string, refunded: string, security_deposit: string, balance: string}, days: ?int}
     */
    private function entry(Folio $folio, array $figures, string $date): array
    {
        [$arrival, $departure, $status] = $this->datesAndStatus($folio);
        $days = $departure !== null && $departure <= $date
            ? (int) CarbonImmutable::parse($departure)->diffInDays(CarbonImmutable::parse($date))
            : null;

        return [
            'folio_id' => $folio->id,
            'folio' => $folio->number,
            'reservation' => $folio->reservation->reference,
            'payer' => $folio->payerCompany->name
                ?? $folio->payerGuest->full_name
                ?? $folio->reservation->booker->full_name,
            'arrival' => $arrival,
            'departure' => $departure,
            'status' => $status,
            'figures' => $figures,
            'days' => $days,
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: string}
     */
    private function datesAndStatus(Folio $folio): array
    {
        $unit = $folio->reservationUnit;

        if ($unit instanceof ReservationUnit) {
            return [$unit->arrival_date->toDateString(), $unit->departure_date->toDateString(), $unit->status->label()];
        }

        $units = $folio->reservation->units;
        $live = $units->reject(static fn (ReservationUnit $u): bool => in_array($u->status, [UnitStatus::Cancelled, UnitStatus::NoShow], true));
        $shown = $live->isEmpty() ? $units : $live;

        return [
            $shown->min(static fn (ReservationUnit $u) => $u->arrival_date->toDateString()),
            $shown->max(static fn (ReservationUnit $u) => $u->departure_date->toDateString()),
            $folio->reservation->status->label(),
        ];
    }
}
