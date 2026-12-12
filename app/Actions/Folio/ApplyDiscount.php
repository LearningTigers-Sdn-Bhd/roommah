<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Data\Folio\DiscountQuoteData;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\Discount;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\DiscountQuote;
use App\Services\Folio\LineTaxes;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Applies a folio discount to eligible posted charges and reduces their live percent tax lines proportionally.
 */
final class ApplyDiscount
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private DiscountQuote $discountQuote,
        private LineTaxes $lineTaxes,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, Folio $folio, Discount $discount, ?string $amount, string $fingerprint): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $folio->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        return DB::transaction(function () use ($actor, $folio, $discount, $amount, $fingerprint): PostingResult {
            $businessDate = $this->openBusinessDate->lockForProperty($folio->property_id);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $locked = Folio::query()
                ->where('property_id', $folio->property_id)
                ->lockForUpdate()
                ->findOrFail($folio->id);

            $current = Discount::query()
                ->where('property_id', $locked->property_id)
                ->where('active', true)
                ->find($discount->id);

            if ($current === null) {
                return PostingResult::refused(PostingResult::REFUSAL_DISCOUNT_NOT_FOUND);
            }

            if ($locked->status !== FolioStatus::Open) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $locked->loadMissing('property.settings');
            $currency = $locked->property->settings?->currency;

            if ($currency === null) {
                return PostingResult::refused(PostingResult::REFUSAL_MISSING_PRICING_CONFIG, 'Configure the property currency before applying discounts.');
            }

            $quote = $this->discountQuote->quote($locked, $current, $businessDate, $amount);

            if ($quote->lines === []) {
                return PostingResult::refused(PostingResult::REFUSAL_NOTHING_ELIGIBLE);
            }

            if ($quote->amountRefusal !== null) {
                return PostingResult::refused($quote->amountRefusal);
            }

            if (! hash_equals($quote->fingerprint, $fingerprint)) {
                return PostingResult::refused(PostingResult::REFUSAL_QUOTE_CHANGED);
            }

            $date = $businessDate->toDateString();
            $lines = $this->post($actor, $locked, $current, $quote, $date, $currency);

            if ($lines === []) {
                return PostingResult::refused(PostingResult::REFUSAL_NOTHING_ELIGIBLE);
            }

            $propertyId = $locked->property_id;

            activity()
                ->performedOn($locked->loadMissing('reservation')->reservation)
                ->causedBy($actor)
                ->event('folio.discount_applied')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $locked->id,
                    'discount_id' => $current->id,
                    'amount' => $quote->amount,
                    'posting_group' => $lines[0]->posting_group,
                    'charge_line_ids' => array_map(static fn ($line): int => $line->folioLineId, $quote->lines),
                    'lines' => count($lines),
                    'posting_date' => $date,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio discount applied');

            return PostingResult::posted($lines);
        });
    }

    /**
     * @return list<FolioLine>
     */
    private function post(User $actor, Folio $folio, Discount $discount, DiscountQuoteData $quote, string $date, string $currency): array
    {
        $lines = [];
        $postingGroup = (string) Str::uuid();

        foreach ($quote->lines as $target) {
            $share = Money::of((string) $target->share, $currency);

            if (! $share->isPositive()) {
                continue;
            }

            $charge = FolioLine::query()
                ->where('property_id', $folio->property_id)
                ->findOrFail($target->folioLineId);
            $key = 'discount:'.$discount->id.':'.$charge->id;
            $discountLine = $this->writeLine($actor, $folio, $date, $charge->service_date->toDateString(), $key, $postingGroup, [
                'transaction_code_id' => $discount->transaction_code_id,
                'kind' => TransactionKind::Adjustment,
                'description' => $discount->name,
                'quantity' => 1,
                'unit_amount' => (string) $share->negated()->getAmount(),
                'amount' => (string) $share->negated()->getAmount(),
                'parent_line_id' => $charge->id,
            ]);
            $lines[] = $discountLine;

            foreach ($this->lineTaxes->liveTaxLines($charge) as $taxLine) {
                $tax = $this->lineTaxes->taxOf($taxLine, $folio->property_id);

                if ($tax === null || $tax->rate_type !== TaxRateType::Percent) {
                    continue;
                }

                $reduction = Money::of(
                    BigDecimal::of($taxLine->amount)
                        ->multipliedBy($share->getAmount())
                        ->dividedBy($charge->amount, $share->getCurrency()->getDefaultFractionDigits(), RoundingMode::HalfUp),
                    $currency,
                );

                if (! $reduction->isPositive()) {
                    continue;
                }

                $lines[] = $this->writeLine($actor, $folio, $date, $charge->service_date->toDateString(), $key.':tax:'.$tax->id, $postingGroup, [
                    'transaction_code_id' => $taxLine->transaction_code_id,
                    'kind' => TransactionKind::Tax,
                    'description' => $taxLine->description,
                    'quantity' => 1,
                    'unit_amount' => (string) $reduction->negated()->getAmount(),
                    'amount' => (string) $reduction->negated()->getAmount(),
                    'parent_line_id' => $discountLine->id,
                ]);
            }
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function writeLine(
        User $actor,
        Folio $folio,
        string $postingDate,
        string $serviceDate,
        string $key,
        string $postingGroup,
        array $attributes,
    ): FolioLine {
        $line = new FolioLine($attributes);
        $line->property_id = $folio->property_id;
        $line->folio_id = $folio->id;
        $line->posting_group = $postingGroup;
        $line->posting_date = CarbonImmutable::parse($postingDate);
        $line->service_date = CarbonImmutable::parse($serviceDate);
        $line->idempotency_key = $key;
        $line->user_id = $actor->id;
        $line->save();

        return $line->refresh();
    }
}
