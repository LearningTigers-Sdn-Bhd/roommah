<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Actions\Folio\PostingResult;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Reads live charge and tax lines for discounts, tax changes, splits, and edits. Stateless and read-only.
 */
final class LineTaxes
{
    public function chargeRefusal(FolioLine $line, Folio $folio): ?string
    {
        return match (true) {
            $line->payment()->exists() => PostingResult::REFUSAL_PAYMENT_LINE,
            $line->reversal_of_id !== null => PostingResult::REFUSAL_LINE_IS_REVERSAL,
            $line->parent_line_id !== null => PostingResult::REFUSAL_LINE_IS_CHILD,
            $line->reversal()->exists() => PostingResult::REFUSAL_ALREADY_REVERSED,
            $line->kind !== TransactionKind::Charge => PostingResult::REFUSAL_LINE_NOT_TRANSFERABLE,
            $folio->status !== FolioStatus::Open => PostingResult::REFUSAL_FOLIO_NOT_OPEN,
            $line->children()->where('kind', TransactionKind::Adjustment)->whereDoesntHave('reversal')->exists() => PostingResult::REFUSAL_LINE_HAS_DISCOUNT,
            default => null,
        };
    }

    /**
     * @return Collection<int, FolioLine>
     */
    public function liveTaxLines(FolioLine $charge): Collection
    {
        return $charge->children()
            ->where('property_id', $charge->property_id)
            ->where('kind', TransactionKind::Tax)
            ->whereDoesntHave('reversal')
            ->orderBy('id')
            ->get();
    }

    public function taxOf(FolioLine $taxLine, int $propertyId): ?Tax
    {
        return Tax::query()
            ->where('property_id', $propertyId)
            ->where('transaction_code_id', $taxLine->transaction_code_id)
            ->first();
    }

    public function enteredAmount(FolioLine $charge, string $currency): Money
    {
        return Money::of($charge->unit_amount, $currency)->multipliedBy($charge->quantity);
    }
}
