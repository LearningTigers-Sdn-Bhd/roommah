<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;

/**
 * Calculates folio balances directly from the immutable ledger (SUM(amount)), never from stored columns.
 */
final class FolioBalance
{
    public function forFolio(Folio $folio): string
    {
        return (string) FolioLine::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->selectRaw('COALESCE(SUM(amount), 0)::numeric(14, 2) AS balance')
            ->value('balance');
    }

    /**
     * Sum of all non-voided folios per reservation in a property, keyed by reservation id.
     *
     * @param  list<int>  $reservationIds
     * @return array<int, string>
     */
    public function forReservations(int $propertyId, array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        $balances = Folio::query()
            ->where('folios.property_id', $propertyId)
            ->whereIn('folios.reservation_id', $reservationIds)
            ->where('folios.status', '!=', FolioStatus::Voided->value)
            ->join('folio_lines', 'folio_lines.folio_id', '=', 'folios.id')
            ->groupBy('folios.reservation_id')
            ->selectRaw('folios.reservation_id, COALESCE(SUM(folio_lines.amount), 0)::numeric(14, 2) AS balance')
            ->pluck('balance', 'reservation_id');

        return collect($reservationIds)
            ->mapWithKeys(static fn (int $id): array => [$id => (string) ($balances[$id] ?? '0.00')])
            ->all();
    }

    /**
     * Whether any non-voided folio paid by this guest in their property has a non-zero balance.
     */
    public function guestHasOpenBalance(Guest $guest): bool
    {
        return Folio::query()
            ->where('property_id', $guest->property_id)
            ->where('payer_guest_id', $guest->id)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->whereIn(
                'id',
                FolioLine::query()
                    ->where('property_id', $guest->property_id)
                    ->select('folio_id')
                    ->groupBy('folio_id')
                    ->havingRaw('SUM(amount) <> 0'),
            )
            ->exists();
    }
}
