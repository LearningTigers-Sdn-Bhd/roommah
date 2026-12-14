<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * The tourism tax of each reservation unit in a date range: the Tax lines of the property's foreign-guests-only taxes
 * with a posting date in the range, reversals included (they are negative). A tax is found by the transaction code of
 * its lines. A tax line has no source, so the query follows `parent_line_id` up to two levels to the charge, whose
 * source names a unit night or an add-on that belongs to a unit. One grouped query.
 */
final class TourismTaxByUnit
{
    /**
     * @param  list<int>  $reservationIds  The reservations of the units asked for.
     * @return array<int, string> The amount by unit id, with two decimals; a unit with no line has no entry.
     */
    public function forRange(Property $property, ReportFilters $filters, array $reservationIds): array
    {
        $codeIds = array_values(array_map(intval(...), Tax::query()
            ->where('property_id', $property->id)
            ->where('foreign_guests_only', true)
            ->pluck('transaction_code_id')
            ->all()));

        if ($codeIds === [] || $reservationIds === []) {
            return [];
        }

        $type = 'coalesce(tax.source_type, parent.source_type, grand.source_type)';
        $id = 'coalesce(tax.source_id, parent.source_id, grand.source_id)';
        $unitMorph = (new ReservationUnit)->getMorphClass();
        $nightMorph = (new UnitNight)->getMorphClass();
        $addOnMorph = (new UnitAddOn)->getMorphClass();

        $totals = DB::table('folio_lines as tax')
            ->join('folios', 'folios.id', '=', 'tax.folio_id')
            ->leftJoin('folio_lines as parent', 'parent.id', '=', 'tax.parent_line_id')
            ->leftJoin('folio_lines as grand', 'grand.id', '=', 'parent.parent_line_id')
            ->leftJoin('unit_nights', fn ($join) => $join->whereRaw("unit_nights.id = {$id}")->whereRaw("{$type} = ?", [$nightMorph]))
            ->leftJoin('unit_add_ons', fn ($join) => $join->whereRaw("unit_add_ons.id = {$id}")->whereRaw("{$type} = ?", [$addOnMorph]))
            ->where('folios.property_id', $property->id)
            ->where('tax.property_id', $property->id)
            ->whereIn('folios.reservation_id', $reservationIds)
            ->where('tax.kind', TransactionKind::Tax->value)
            ->whereIn('tax.transaction_code_id', $codeIds)
            ->whereBetween('tax.posting_date', [$filters->from, $filters->to])
            ->selectRaw("coalesce(case when {$type} = ? then {$id} end, unit_nights.reservation_unit_id, unit_add_ons.reservation_unit_id) as unit_id, sum(tax.amount) as total", [$unitMorph])
            ->groupByRaw('1')
            ->get();
        $amounts = [];

        foreach ($totals as $row) {
            if ($row->unit_id !== null) {
                $amounts[(int) $row->unit_id] = (string) BigDecimal::of((string) $row->total)->toScale(2, RoundingMode::HalfUp);
            }
        }

        return $amounts;
    }
}
