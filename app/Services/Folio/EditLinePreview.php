<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Actions\Folio\PostingResult;
use App\Data\Folio\EditLineData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\StayLedgerRepository;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Support\Collection;

final class EditLinePreview
{
    public function __construct(
        private LineTaxes $lineTaxes,
        private TaxCalculator $taxes,
        private StayLedgerRepository $stays,
    ) {}

    /** @return array{description: string, unitAmount: string, quantity: int, taxIds: list<int>} */
    public function fields(Folio $folio, FolioLine $line): array
    {
        $codes = $this->lineTaxes->liveTaxLines($line)->pluck('transaction_code_id');

        return [
            'description' => $line->description,
            'unitAmount' => $line->unit_amount,
            'quantity' => $line->quantity,
            'taxIds' => array_values($folio->property->taxes()->whereIn('transaction_code_id', $codes)->pluck('id')->all()),
        ];
    }

    /** @return array{before: string|null, after: string|null, refusal: string|null} */
    public function preview(Folio $folio, FolioLine $line, EditLineData $edit): array
    {
        if (! $folio->property->businessDates()->where('status', BusinessDateStatus::Open)->exists()) {
            return ['before' => null, 'after' => null, 'refusal' => PostingResult::REFUSAL_NO_BUSINESS_DATE];
        }

        $plan = $this->plan($folio, $line, $edit, $this->lineTaxes->liveTaxLines($line));

        return [
            'before' => $plan['before'],
            'after' => $plan['tax']->grossAmount === null ? null : (string) $plan['tax']->grossAmount->getAmount(),
            'refusal' => $plan['tax']->refusalReason,
        ];
    }

    /**
     * @param  Collection<int, FolioLine>  $live
     * @return array{before: string|null, unitAmount: Money|null, tax: TaxCalculationResult}
     */
    public function plan(Folio $folio, FolioLine $line, EditLineData $edit, Collection $live): array
    {
        $folio->loadMissing('property.settings');
        $currency = $folio->property->settings?->currency;
        $refusal = $this->refusal($folio, $line, $edit, $currency);

        if ($refusal !== null || $currency === null) {
            return ['before' => null, 'unitAmount' => null, 'tax' => TaxCalculationResult::refused($refusal ?? PostingResult::REFUSAL_MISSING_PRICING_CONFIG)];
        }

        $before = $live->reduce(static fn (Money $sum, FolioLine $tax): Money => $sum->plus($tax->amount), Money::of($line->amount, $currency));
        $unitAmount = Money::of($edit->amount, $currency);

        return [
            'before' => (string) $before->getAmount(),
            'unitAmount' => $unitAmount,
            'tax' => $this->calculate($folio, $line, $edit, $live, $unitAmount),
        ];
    }

    private function refusal(Folio $folio, FolioLine $line, EditLineData $edit, ?string $currency): ?string
    {
        return match (true) {
            $line->property_id !== $folio->property_id, $line->folio_id !== $folio->id => PostingResult::REFUSAL_FOLIO_NOT_OPEN,
            $currency === null => PostingResult::REFUSAL_MISSING_PRICING_CONFIG,
            $line->source_type === 'unit_night', str_starts_with($line->idempotency_key, 'night:') => PostingResult::REFUSAL_NIGHT_LINE,
            str_starts_with($line->idempotency_key, 'payment:') => PostingResult::REFUSAL_PAYMENT_LINE,
            trim($edit->description) === '', mb_strlen($edit->description) > 120 => 'edit_invalid',
            $edit->quantity < 1, $edit->quantity > 999 => PostingResult::REFUSAL_QUANTITY_INVALID,
            preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $edit->amount) !== 1, ! BigDecimal::of($edit->amount)->isPositive() => PostingResult::REFUSAL_AMOUNT_INVALID,
            default => $this->lineTaxes->chargeRefusal($line, $folio),
        };
    }

    /** @param Collection<int, FolioLine> $live */
    private function calculate(Folio $folio, FolioLine $line, EditLineData $edit, Collection $live, Money $unitAmount): TaxCalculationResult
    {
        $selected = $folio->property->taxes()->where('enabled', true)->whereKey($edit->taxIds)->get();

        if ($selected->count() !== count($edit->taxIds)) {
            return TaxCalculationResult::refused(PostingResult::REFUSAL_TAX_NOT_AVAILABLE);
        }

        $tax = $this->taxes->calculateWithTaxes(
            $folio->property,
            $selected,
            $unitAmount->multipliedBy($edit->quantity),
            (string) $edit->quantity,
            $this->stays->nationalityForLineSource($line->source_type, $line->source_id),
        );

        if ($tax->refusalReason !== null) {
            return $tax;
        }

        if ($tax->netAmount?->isGreaterThan('9999999999.99') || array_any($tax->taxes, static fn ($item): bool => $item->amount->isGreaterThan('9999999999.99'))) {
            return TaxCalculationResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        $beforeTaxByCode = $live->pluck('amount', 'transaction_code_id');
        $sameTaxes = $live->count() === count($tax->taxes) && array_all(
            $tax->taxes,
            static fn ($item): bool => $beforeTaxByCode->has($item->transactionCodeId)
                && $item->amount->isEqualTo($beforeTaxByCode->get($item->transactionCodeId)),
        );

        return trim($edit->description) === $line->description && $edit->quantity === $line->quantity
            && $unitAmount->isEqualTo($line->unit_amount) && $tax->netAmount?->isEqualTo($line->amount) && $sameTaxes
            ? TaxCalculationResult::refused('nothing_changed')
            : $tax;
    }
}
