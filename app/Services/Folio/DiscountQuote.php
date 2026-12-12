<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Actions\Folio\PostingResult;
use App\Data\Folio\DiscountQuoteData;
use App\Data\Folio\DiscountQuoteLineData;
use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\Discount;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Quotes a folio discount without writing. ApplyDiscount recalculates under lock and checks the fingerprint.
 */
final class DiscountQuote
{
    public function quote(Folio $folio, Discount $discount, CarbonImmutable $businessDate, ?string $amount = null): DiscountQuoteData
    {
        $folio->loadMissing('property.settings');
        $currency = $folio->property->settings?->currency;

        if ($currency === null) {
            throw new InvalidArgumentException('The property needs settings with a currency to quote a discount.');
        }

        $charges = $this->eligibleCharges($folio, $discount, $businessDate);
        $subtotal = $charges->reduce(
            static fn (Money $sum, FolioLine $line): Money => $sum->plus($line->amount),
            Money::zero($currency),
        );
        [$resolvedAmount, $refusal] = $this->resolveAmount($discount, $amount, $subtotal);
        $shares = $refusal === null && ($resolvedAmount !== null || $discount->type === DiscountType::Percent)
            ? $this->shares($discount, $charges, $subtotal, (string) $resolvedAmount, $currency)
            : [];

        $percentTotal = $refusal === null && $discount->type === DiscountType::Percent
            ? (string) array_reduce(
                $shares,
                static fn (Money $sum, Money $share): Money => $sum->plus($share),
                Money::zero($currency),
            )->getAmount()
            : $resolvedAmount;

        return new DiscountQuoteData(
            lines: array_values($charges->map(
                static fn (FolioLine $line): DiscountQuoteLineData => DiscountQuoteLineData::fromLine(
                    $line,
                    isset($shares[$line->id]) ? (string) $shares[$line->id]->getAmount() : null,
                ),
            )->all()),
            subtotal: (string) $subtotal->getAmount(),
            amount: $percentTotal,
            amountRefusal: $refusal,
            fingerprint: $this->fingerprint($discount, $businessDate, $charges),
        );
    }

    /**
     * @return Collection<int, FolioLine>
     */
    private function eligibleCharges(Folio $folio, Discount $discount, CarbonImmutable $businessDate): Collection
    {
        if ($folio->status !== FolioStatus::Open) {
            return new Collection;
        }

        return FolioLine::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->where('kind', TransactionKind::Charge)
            ->whereNull('parent_line_id')
            ->whereNull('reversal_of_id')
            ->where('amount', '>', 0)
            ->whereDate('posting_date', '<=', $businessDate->toDateString())
            ->whereDoesntHave('reversal')
            ->whereDoesntHave('children', static fn ($children) => $children
                ->where('kind', TransactionKind::Adjustment)
                ->whereDoesntHave('reversal'))
            ->whereNotExists(static fn ($used) => $used->selectRaw('1')
                ->from('folio_lines as used')
                ->whereColumn('used.property_id', 'folio_lines.property_id')
                ->whereRaw("used.idempotency_key = 'discount:".(int) $discount->id.":' || folio_lines.id::text"))
            ->whereHas('transactionCode', static fn ($code) => match ($discount->scope) {
                DiscountScope::RoomOnly => $code->whereIn('system_key', SystemTransactionCode::roomRevenueKeys()),
                DiscountScope::AllCharges => $code->where('kind', TransactionKind::Charge),
                DiscountScope::Selected => $code->whereIn('id', $discount->selectedTransactionCodes()->select('transaction_codes.id')),
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveAmount(Discount $discount, ?string $given, Money $subtotal): array
    {
        if ($discount->type === DiscountType::Percent) {
            return [null, null];
        }

        $amount = $given ?? ($discount->type === DiscountType::Fixed ? $discount->value : null);

        if ($amount === null) {
            return [null, PostingResult::REFUSAL_AMOUNT_REQUIRED];
        }

        if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $amount) !== 1
            || BigDecimal::of($amount)->isLessThanOrEqualTo(0)
            || BigDecimal::of($amount)->isGreaterThan($subtotal->getAmount())) {
            return [$amount, PostingResult::REFUSAL_AMOUNT_INVALID];
        }

        if ($given !== null
            && $discount->type === DiscountType::Fixed
            && ! $discount->allow_override
            && ($discount->value === null || ! BigDecimal::of($given)->isEqualTo($discount->value))) {
            return [$amount, PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED];
        }

        return [(string) BigDecimal::of($amount)->toScale(2), null];
    }

    /**
     * @param  Collection<int, FolioLine>  $charges
     * @return array<int, Money>
     */
    private function shares(Discount $discount, Collection $charges, Money $subtotal, string $amount, string $currency): array
    {
        $shares = [];

        if ($discount->type === DiscountType::Percent) {
            $rate = BigDecimal::of((string) $discount->value)->dividedBy(100, 8);

            foreach ($charges as $line) {
                $shares[$line->id] = Money::of($line->amount, $currency)->multipliedBy($rate, RoundingMode::HalfUp);
            }

            return $shares;
        }

        $total = Money::of($amount, $currency);
        $rest = $total;
        $digits = $total->getCurrency()->getDefaultFractionDigits();

        foreach ($charges as $index => $line) {
            $shares[$line->id] = $index === $charges->count() - 1
                ? $rest
                : Money::of(
                    BigDecimal::of($amount)->multipliedBy($line->amount)->dividedBy($subtotal->getAmount(), $digits, RoundingMode::HalfUp),
                    $currency,
                );
            $rest = $rest->minus($shares[$line->id]);
        }

        return $shares;
    }

    /**
     * @param  Collection<int, FolioLine>  $charges
     */
    private function fingerprint(Discount $discount, CarbonImmutable $businessDate, Collection $charges): string
    {
        return hash('sha256', (string) json_encode([
            'discount' => [
                $discount->id,
                $discount->updated_at?->format('Y-m-d H:i:s.u'),
                $discount->type->value,
                $discount->value,
                $discount->scope->value,
                $discount->selectedTransactionCodes()->pluck('transaction_codes.id')->sort()->values()->all(),
            ],
            'business_date' => $businessDate->toDateString(),
            'lines' => $charges->map(static fn (FolioLine $line): array => [$line->id, $line->amount])->all(),
        ]));
    }
}
