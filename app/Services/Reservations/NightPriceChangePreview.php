<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Folio\PostingResult;
use App\Actions\Reservations\NightPriceResult;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\NightChargeQuote;
use App\Services\Folio\NightInclusions;
use App\Services\Folio\NightQuote;
use App\Services\Folio\QuotedCharge;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Shared preview and write-plan calculator for nightly price changes.
 * Refuses terminal unit states (CheckedOut, Cancelled, NoShow) and closed folios/dates.
 */
final class NightPriceChangePreview
{
    private const string PRICE_PATTERN = '/^\d{1,10}(\.\d{1,2})?$/';

    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private NightChargeQuote $nightChargeQuote,
        private FolioRouter $folioRouter,
        private StayLedgerRepository $stays,
    ) {}

    /**
     * @param  list<int>  $nightIds
     */
    public function plan(ReservationUnit $unit, array $nightIds, string $price, ?string $lockedBusinessDate = null, bool $forPosting = false): NightPricePlan
    {
        if (! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
            return NightPricePlan::refused(NightPriceResult::REFUSAL_UNIT_NOT_OPEN);
        }

        if ($unit->stay_type === StayType::DayUse) {
            return NightPricePlan::refused(NightPriceResult::REFUSAL_DAY_USE_UNIT);
        }

        $ids = array_values(array_unique($nightIds));
        $nights = $ids === []
            ? new EloquentCollection
            : $unit->nights()->whereIn('id', $ids)->with('ratePlan')->orderBy('date')->get();

        if ($nights->isEmpty() || $nights->count() !== count($ids)) {
            return NightPricePlan::refused(NightPriceResult::REFUSAL_NIGHTS_INVALID);
        }

        if (preg_match(self::PRICE_PATTERN, $price) !== 1) {
            return NightPricePlan::refused(NightPriceResult::REFUSAL_PRICE_INVALID);
        }

        $property = $unit->property;
        $currency = $property->settings->currency;
        $newPrice = Money::of($price, $currency);
        $unit->loadMissing('discount', 'reservation', 'roomType');

        $changing = $nights->reject(
            fn (UnitNight $night): bool => $newPrice->isEqualTo($night->amount) && ! $this->hasDiscount($unit, $night),
        )->values();

        if ($changing->isEmpty()) {
            return NightPricePlan::planned([], $lockedBusinessDate, Money::zero($currency));
        }

        $chargedKeys = FolioLine::query()
            ->where('property_id', $unit->property_id)
            ->whereIn('idempotency_key', $changing->map(static fn (UnitNight $n): string => 'night:'.$n->id)->all())
            ->pluck('idempotency_key')
            ->flip();

        $businessDate = $lockedBusinessDate;

        if ($chargedKeys->isNotEmpty()) {
            if (! $forPosting) {
                $current = $this->currentBusinessDate->get($property);
                $businessDate = $current?->status === BusinessDateStatus::Open ? $current->date->toDateString() : null;
            }

            if ($businessDate === null) {
                return NightPricePlan::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }
        }

        $chargedNights = $changing->filter(static fn (UnitNight $n): bool => $chargedKeys->has('night:'.$n->id));
        $liveLines = $this->liveLines($unit->property_id, $chargedNights);

        if ($liveLines->isNotEmpty()) {
            $childFolioIds = FolioLine::query()
                ->where('property_id', $unit->property_id)
                ->whereIn('parent_line_id', $liveLines->pluck('id')->all())
                ->pluck('folio_id')
                ->all();

            $folios = Folio::query()
                ->where('property_id', $unit->property_id)
                ->whereIn('id', array_unique([...$liveLines->pluck('folio_id')->all(), ...$childFolioIds]))
                ->orderBy('id')
                ->get();

            foreach ($folios as $folio) {
                if ($folio->status !== FolioStatus::Open) {
                    return NightPricePlan::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                }
            }
        }

        $roomCode = TransactionCode::query()
            ->where('property_id', $unit->property_id)
            ->where('system_key', SystemTransactionCode::RoomRevenue->value)
            ->first();

        if ($roomCode === null) {
            return NightPricePlan::refused(PostingResult::REFUSAL_MISSING_TRANSACTION_CODE);
        }

        $taxes = $this->nightChargeQuote->propertyTaxes($property);
        $rules = NightInclusions::load($property);
        $nationality = $this->stays->nationalityForUnit($unit);
        $firstDate = substr((string) $unit->nights()->min('date'), 0, 10);
        $planned = [];
        $difference = Money::zero($currency);

        foreach ($changing as $night) {
            $isCharged = $chargedKeys->has('night:'.$night->id);
            $isFirst = $night->date->toDateString() === $firstDate;
            $repriced = clone $night;
            $repriced->override_amount = (string) $newPrice->getAmount();
            $fixKey = $isCharged ? 'night:'.$night->id.':fix:'.$this->nextFix($unit->property_id, $night->id) : null;
            $quote = $this->nightChargeQuote->quote($property, $taxes, $unit, $repriced, $isFirst, $roomCode, $nationality, $fixKey, rules: $rules);

            if ($quote->isRefused()) {
                return NightPricePlan::refused((string) $quote->refusal);
            }

            if ($quote->taxRefusal() !== null) {
                return NightPricePlan::refused((string) $quote->taxRefusal());
            }

            $targets = [];

            if ($isCharged) {
                foreach ($quote->charges as $charge) {
                    $folio = $this->folioRouter->targetFor($unit, $charge->code, $charge->follows);

                    if ($folio !== null && $folio->status !== FolioStatus::Open) {
                        return NightPricePlan::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                    }

                    $targets[$charge->key] = $folio;
                }
            }

            $lines = array_values($liveLines->where('source_id', $night->id)->all());
            $oldTotal = $isCharged
                ? array_reduce($lines, fn (Money $sum, FolioLine $l): Money => $sum->plus($this->treeTotal($l, $currency)), Money::zero($currency))
                : $this->scheduledTotal($property, $taxes, $unit, $night, $isFirst, $roomCode, $nationality, $currency, $rules);
            $newTotal = $this->quoteTotal($quote, $currency);
            $difference = $difference->plus($newTotal)->minus($oldTotal);

            $planned[] = new PlannedNightPrice($night, $isCharged, $lines, $quote, $fixKey, $targets, $oldTotal, $newTotal);
        }

        return NightPricePlan::planned($planned, $businessDate, $difference);
    }

    private function hasDiscount(ReservationUnit $unit, UnitNight $night): bool
    {
        return $night->override_amount === null
            && (BigDecimal::of($night->discount_amount)->isPositive() || $unit->discount_id !== null);
    }

    /**
     * @param  Collection<int, UnitNight>  $nights
     * @return Collection<int, FolioLine>
     */
    private function liveLines(int $propertyId, Collection $nights): Collection
    {
        if ($nights->isEmpty()) {
            return collect();
        }

        return FolioLine::query()
            ->where('property_id', $propertyId)
            ->where('source_type', (new UnitNight)->getMorphClass())
            ->whereIn('source_id', $nights->pluck('id')->all())
            ->whereNull('parent_line_id')
            ->whereNull('reversal_of_id')
            ->where('kind', '<>', TransactionKind::Payment->value)
            ->whereDoesntHave('reversal')
            ->orderBy('id')
            ->get();
    }

    private function nextFix(int $propertyId, int $nightId): int
    {
        $prefix = 'night:'.$nightId.':fix:';

        $max = FolioLine::query()
            ->where('property_id', $propertyId)
            ->where('idempotency_key', 'like', $prefix.'%')
            ->pluck('idempotency_key')
            ->map(static fn (string $key): string => substr($key, strlen($prefix)))
            ->filter(static fn (string $rest): bool => ctype_digit($rest))
            ->map(static fn (string $rest): int => (int) $rest)
            ->max();

        return (int) $max + 1;
    }

    private function treeTotal(FolioLine $line, string $currency): Money
    {
        $total = Money::of($line->amount, $currency);

        foreach ($line->children()->whereDoesntHave('reversal')->get() as $child) {
            $total = $total->plus($this->treeTotal($child, $currency));
        }

        return $total;
    }

    /**
     * @param  Collection<int, Tax>  $taxes
     */
    private function scheduledTotal(Property $property, Collection $taxes, ReservationUnit $unit, UnitNight $night, bool $isFirst, TransactionCode $roomCode, ?string $nationality, string $currency, NightInclusions $rules): Money
    {
        $quote = $this->nightChargeQuote->quote($property, $taxes, $unit, $night, $isFirst, $roomCode, $nationality, rules: $rules);

        return $quote->isRefused() || $quote->taxRefusal() !== null
            ? Money::of($night->amount, $currency)
            : $this->quoteTotal($quote, $currency);
    }

    private function quoteTotal(NightQuote $quote, string $currency): Money
    {
        return array_reduce($quote->charges, static function (Money $sum, QuotedCharge $charge): Money {
            $sum = $sum->plus($charge->lineAmount);

            foreach ($charge->discounts as $discount) {
                $sum = $sum->minus($discount->amount);
            }

            foreach ($charge->tax->taxes as $component) {
                $sum = $sum->plus($component->amount);
            }

            return $sum;
        }, Money::zero($currency));
    }
}
