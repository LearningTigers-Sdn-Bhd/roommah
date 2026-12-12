<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Folio\FolioLine;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Calculates posted balance, scheduled total, projected total, line counts, and discount eligibility.
 */
final class FolioStatementTotals
{
    /**
     * @param  list<FolioRowData>  $postedRows
     * @param  list<FolioRowData>  $scheduledRows
     * @return array{balance: string|null, scheduledTotal: string, projectedTotal: string, lineCount: int}
     */
    public function summarize(?string $postedBalance, array $postedRows, array $scheduledRows): array
    {
        $scheduled = BigDecimal::zero();

        foreach ($scheduledRows as $row) {
            if ($row->onFolio === null) {
                $scheduled = $scheduled->plus($row->amount);
            }
        }

        $projected = BigDecimal::of($postedBalance ?? '0')->plus($scheduled);
        $lineCount = 0;

        foreach ($postedRows as $row) {
            if ($row->onFolio === null) {
                $lineCount++;
            }
        }

        return [
            'balance' => $postedBalance,
            'scheduledTotal' => (string) $scheduled->toScale(2),
            'projectedTotal' => (string) $projected->toScale(2),
            'lineCount' => $lineCount,
        ];
    }

    /**
     * @param  EloquentCollection<int, FolioLine>  $lines
     */
    public function hasDiscountableCharge(EloquentCollection $lines): bool
    {
        $reversed = $lines->pluck('reversal_of_id')->filter()->flip();
        $discounted = $lines
            ->filter(static fn (FolioLine $line): bool => $line->kind === TransactionKind::Adjustment
                && $line->parent_line_id !== null
                && $line->reversal_of_id === null
                && ! $reversed->has($line->id))
            ->pluck('parent_line_id')
            ->flip();

        return $lines->contains(static fn (FolioLine $line): bool => $line->kind === TransactionKind::Charge
            && $line->parent_line_id === null
            && $line->reversal_of_id === null
            && ! $reversed->has($line->id)
            && ! $discounted->has($line->id));
    }
}
