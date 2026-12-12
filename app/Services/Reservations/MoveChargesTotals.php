<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Calculates before and after posted balances per folio for a proposed MoveCharges selection.
 */
final class MoveChargesTotals
{
    /**
     * @param  Collection<int, Folio>  $folios
     * @param  list<array{id: int, folio_id: int, total: string}>  $selectedLines
     * @return array<int, array{before: string, delta: string, after: string}>
     */
    public function calculate(int $propertyId, Collection $folios, Folio $target, array $selectedLines): array
    {
        $folioIds = $folios->keys()->all();
        $rawBalances = $folioIds === [] ? [] : FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('folio_id', $folioIds)
            ->groupBy('folio_id')
            ->selectRaw('folio_id, SUM(amount)::numeric(14,2) AS balance')
            ->pluck('balance', 'folio_id')
            ->all();

        $deltas = [];

        foreach ($folioIds as $id) {
            $deltas[$id] = BigDecimal::zero();
        }

        foreach ($selectedLines as $line) {
            $amt = BigDecimal::of($line['total']);
            $deltas[$line['folio_id']] = ($deltas[$line['folio_id']] ?? BigDecimal::zero())->minus($amt);
            $deltas[$target->id] = ($deltas[$target->id] ?? BigDecimal::zero())->plus($amt);
        }

        $result = [];

        foreach ($folioIds as $id) {
            $before = BigDecimal::of((string) ($rawBalances[$id] ?? '0'));
            $delta = $deltas[$id];
            $result[$id] = [
                'before' => (string) $before->toScale(2),
                'delta' => (string) $delta->toScale(2),
                'after' => (string) $before->plus($delta)->toScale(2),
            ];
        }

        return $result;
    }
}
