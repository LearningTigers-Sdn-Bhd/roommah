<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Folio\TransferLines;
use App\Models\Folio\Folio;
use App\Models\Reservations\Reservation;

/**
 * Read-only preview for MoveCharges: combines movable candidates and exact before/after folio balances.
 */
final class MoveChargesPreview
{
    public function __construct(
        private MoveChargesCandidates $candidates,
        private MoveChargesTotals $totals,
    ) {}

    /**
     * @param  list<int>  $selectedLineIds
     * @return array{
     *     target_folio_id: int,
     *     max_lines: int,
     *     candidates: list<array{id: int, folio_id: int, description: string, service_date: string, total: string, child_folio_totals: array<int, string>}>,
     *     selected_count: int,
     *     balances: array<int, array{before: string, delta: string, after: string}>,
     * }
     */
    public function preview(Reservation $reservation, Folio $target, array $selectedLineIds = []): array
    {
        $found = $this->candidates->for($reservation, $target);
        $selectedSet = array_flip($selectedLineIds);
        $selected = array_values(array_filter(
            $found['lines'],
            static fn (array $line): bool => isset($selectedSet[$line['id']]),
        ));

        return [
            'target_folio_id' => $target->id,
            'max_lines' => TransferLines::MAX_LINES,
            'candidates' => $found['lines'],
            'selected_count' => count($selected),
            'balances' => $this->totals->calculate($reservation->property_id, $found['folios'], $target, $selected),
        ];
    }
}
