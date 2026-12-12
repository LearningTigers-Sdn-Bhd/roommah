<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Computes per-folio before/after balances and a staleness fingerprint for ManualFolioPreview and PostManualBatch.
 */
final class ManualFolioPreviewTotals
{
    /**
     * @param  Collection<int, Folio>  $folios
     * @param  list<array{key: string, type: string, folio_id: int, net_effect: string, taxes: list<array{name: string, amount: string}>, refusal: string|null}>  $evaluatedRows
     * @return array{folios: array<int, array{before: string, delta: string, after: string}>, fingerprint: string}
     */
    public function summarize(int $propertyId, CarbonImmutable $businessDate, Collection $folios, array $evaluatedRows): array
    {
        $folioIds = $folios->keys()->all();
        $rawBalances = $folioIds === [] ? [] : FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('folio_id', $folioIds)
            ->groupBy('folio_id')
            ->selectRaw('folio_id, SUM(amount)::numeric(14,2) AS balance, COUNT(id) AS line_count')
            ->get()
            ->keyBy('folio_id');

        $deltas = [];

        foreach ($folioIds as $id) {
            $deltas[$id] = BigDecimal::zero();
        }

        foreach ($evaluatedRows as $row) {
            if ($row['refusal'] !== null) {
                continue;
            }

            $deltas[$row['folio_id']] = ($deltas[$row['folio_id']] ?? BigDecimal::zero())->plus($row['net_effect']);
        }

        $summary = [];
        $fingerprintState = [];

        foreach ($folioIds as $id) {
            $stat = $rawBalances->get($id);
            $before = BigDecimal::of((string) ($stat->balance ?? '0'));
            $delta = $deltas[$id];
            $summary[$id] = [
                'before' => (string) $before->toScale(2),
                'delta' => (string) $delta->toScale(2),
                'after' => (string) $before->plus($delta)->toScale(2),
            ];
            $fingerprintState[$id] = [
                'balance' => (string) $before->toScale(2),
                'count' => (int) ($stat->line_count ?? 0),
                'status' => $folios->get($id)?->status->value,
            ];
        }

        $fingerprint = hash('sha256', (string) json_encode([
            'business_date' => $businessDate->toDateString(),
            'folios' => $fingerprintState,
            'rows' => array_map(static fn (array $r): array => [$r['key'], $r['type'], $r['folio_id'], $r['net_effect'], $r['refusal']], $evaluatedRows),
        ]));

        return ['folios' => $summary, 'fingerprint' => $fingerprint];
    }
}
