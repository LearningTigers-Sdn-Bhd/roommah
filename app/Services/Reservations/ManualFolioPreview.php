<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ManualRowData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\BusinessDates\CurrentBusinessDate;
use Carbon\CarbonImmutable;

/**
 * Read-only preview orchestrator for Manual Folio batches. Shares validation, tax math,
 * and staleness fingerprinting with PostManualBatch.
 */
final class ManualFolioPreview
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private ManualFolioPreviewLines $lines,
        private ManualFolioPreviewTotals $totals,
    ) {}

    /**
     * @param  list<ManualRowData>  $rows
     * @return array{
     *     rows: list<array{key: string, type: string, folio_id: int, net_effect: string, taxes: list<array{name: string, amount: string}>, refusal: string|null}>,
     *     folios: array<int, array{before: string, delta: string, after: string}>,
     *     fingerprint: string,
     *     has_errors: bool,
     * }
     */
    public function preview(
        Property $property,
        Reservation $reservation,
        Folio $folio,
        array $rows,
        ?CarbonImmutable $businessDate = null,
    ): array {
        $property->loadMissing('settings');
        $date = $businessDate;
        if ($date === null) {
            $current = $this->currentBusinessDate->get($property);
            $date = $current?->status === BusinessDateStatus::Open ? $current->date : null;
        }

        if ($date === null) {
            return ['rows' => [], 'folios' => [], 'fingerprint' => '', 'has_errors' => true];
        }

        $folioIds = array_values(array_unique([$folio->id, ...array_map(static fn (ManualRowData $r): int => $r->folioId, $rows)]));
        sort($folioIds);
        $folios = Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->whereIn('id', $folioIds)
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $evaluated = $this->lines->evaluate($property, $reservation, $date, $folios, $rows);
        $summary = $this->totals->summarize($property->id, $date, $folios, $evaluated);

        return [
            'rows' => $evaluated,
            'folios' => $summary['folios'],
            'fingerprint' => $summary['fingerprint'],
            'has_errors' => array_any($evaluated, static fn (array $r): bool => $r['refusal'] !== null),
        ];
    }
}
