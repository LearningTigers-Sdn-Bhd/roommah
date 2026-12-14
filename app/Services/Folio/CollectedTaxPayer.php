<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Enums\Folio\FolioType;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Services\Folio\Contracts\BillableUnit;
use Closure;
use Illuminate\Support\Collection;

/**
 * Determines which collect-at-check-in taxes (e.g. tourism tax) route to the unit's own folio
 * when a company pays the room folio and does not pay collected taxes.
 */
final class CollectedTaxPayer
{
    /**
     * @return list<int>
     */
    public function guestTaxIds(BillableUnit $unit, ?Folio $chargeFolio): array
    {
        if ($chargeFolio === null || ! $this->guestPays($unit, $chargeFolio)) {
            return [];
        }

        return array_values(array_map(intval(...), Tax::query()
            ->where('property_id', $unit->unitPropertyId())
            ->where('enabled', true)
            ->where('collect_at_check_in', true)
            ->orderBy('id')
            ->pluck('id')
            ->all()));
    }

    /**
     * @param  Collection<int, Tax>  $taxes
     * @param  Collection<int, Folio>  $folios
     * @return Closure(int, ?int): list<int>
     */
    public function resolverFor(Collection $taxes, Collection $folios, ?string $bookingCollectedTaxesPayer): Closure
    {
        $collectedTaxIds = array_values(array_map(intval(...), $taxes->where('enabled', true)->where('collect_at_check_in', true)->sortBy('id')->pluck('id')->all()));
        $folios = $folios->keyBy('id');

        return static function (int $unitId, ?int $targetFolioId) use ($collectedTaxIds, $folios, $bookingCollectedTaxesPayer): array {
            if ($targetFolioId === null) {
                return [];
            }

            $folio = $folios->get($targetFolioId);

            if (! $folio instanceof Folio) {
                return [];
            }

            if ($folio->type === FolioType::Unit && $folio->reservation_unit_id === $unitId) {
                return [];
            }

            $company = $folio->payerCompany;

            if ($company === null) {
                return [];
            }

            $guestPays = $bookingCollectedTaxesPayer === null
                ? ! $company->pays_collected_taxes
                : $bookingCollectedTaxesPayer === 'guest';

            return $guestPays ? $collectedTaxIds : [];
        };
    }

    private function guestPays(BillableUnit $unit, Folio $folio): bool
    {
        if ($folio->type === FolioType::Unit && $folio->reservation_unit_id === $unit->unitId()) {
            return false;
        }

        $company = $folio->loadMissing('payerCompany')->payerCompany;

        if ($company === null) {
            return false;
        }

        $bookingPayer = $unit->unitReservation()->reservationCollectedTaxesPayer();

        return $bookingPayer === null ? ! $company->pays_collected_taxes : $bookingPayer === 'guest';
    }
}
