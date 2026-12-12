<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Data\Folio\SplitPartData;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\LineTaxes;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Splits a live posted charge into 2..20 parts across Open folios of the same reservation by
 * reversing the original charge tree and posting each part with recalculated taxes under one posting_group.
 */
final class SplitLine
{
    public const int MAX_PARTS = 20;

    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private LineTaxes $lineTaxes,
        private ReverseLine $reverseLine,
        private PostFolioCharge $postFolioCharge,
        private TaxCalculator $taxCalculator,
        private StayLedgerRepository $stays,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<SplitPartData>  $parts
     */
    public function __invoke(User $actor, FolioLine $line, array $parts, string $reason): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $line->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        return DB::transaction(function () use ($actor, $line, $parts, $reason): PostingResult {
            $propertyId = $line->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $source = FolioLine::query()->where('property_id', $propertyId)->with('transactionCode')->findOrFail($line->id);
            $folioIds = array_values(array_unique([...$this->reverseLine->collectAffectedFolioIds($source), ...array_map(static fn (SplitPartData $p): int => $p->folioId, $parts)]));
            sort($folioIds);

            $folios = Folio::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $folioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $folio = $folios->get($source->folio_id);

            if (! $folio instanceof Folio) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $refusal = $this->lineTaxes->chargeRefusal($source, $folio);

            if ($refusal !== null) {
                return PostingResult::refused(
                    in_array($refusal, [PostingResult::REFUSAL_LINE_IS_CHILD, PostingResult::REFUSAL_LINE_IS_REVERSAL, PostingResult::REFUSAL_ALREADY_REVERSED], true)
                        ? PostingResult::REFUSAL_LINE_NOT_TRANSFERABLE
                        : $refusal,
                );
            }

            if (count($parts) < 2
                || count($parts) > self::MAX_PARTS
                || $folios->count() !== count($folioIds)
                || array_any($parts, static fn (SplitPartData $p): bool => preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $p->amount) !== 1 || ! BigDecimal::of($p->amount)->isPositive())) {
                return PostingResult::refused(PostingResult::REFUSAL_SPLIT_INVALID);
            }

            if ($folios->contains(static fn (Folio $other): bool => $other->reservation_id !== $folio->reservation_id)) {
                return PostingResult::refused(PostingResult::REFUSAL_DIFFERENT_RESERVATION);
            }

            if ($folios->contains(static fn (Folio $other): bool => $other->status !== FolioStatus::Open)) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $folio->loadMissing('property.settings', 'reservation');
            $currency = $folio->property->settings?->currency;

            if ($currency === null) {
                return PostingResult::refused(PostingResult::REFUSAL_MISSING_PRICING_CONFIG);
            }

            $sum = Money::zero($currency);

            foreach ($parts as $part) {
                $sum = $sum->plus($part->amount);
            }

            if (! $sum->isEqualTo($this->lineTaxes->enteredAmount($source, $currency))) {
                return PostingResult::refused(PostingResult::REFUSAL_SPLIT_TOTAL_MISMATCH);
            }

            $originalTaxes = $this->lineTaxes->liveTaxLines($source);
            $taxes = $originalTaxes
                ->map(fn (FolioLine $tl): ?Tax => $this->lineTaxes->taxOf($tl, $propertyId))
                ->filter()
                ->values();
            $nationality = $this->stays->nationalityForLineSource($source->source_type, $source->source_id);
            /** @var list<TaxCalculationResult> $calculations */
            $calculations = [];

            foreach ($parts as $index => $part) {
                $partTaxes = $index === 0 ? $taxes : $taxes->reject(static fn (Tax $t): bool => $t->rate_type === TaxRateType::Flat)->values();
                $calculation = $this->taxCalculator->calculateWithTaxes(
                    $folio->property,
                    $partTaxes,
                    Money::of($part->amount, $currency),
                    $index === 0 ? (string) $source->quantity : '1',
                    $nationality,
                );

                if (! $calculation->isCalculated()) {
                    return PostingResult::refused((string) ($calculation->refusalReason ?? PostingResult::REFUSAL_TAX_NOT_AVAILABLE));
                }

                $calculations[] = $calculation;
            }

            if (! $this->preservesAmounts($source, $originalTaxes, $calculations)) {
                return PostingResult::refused(
                    PostingResult::REFUSAL_SPLIT_TOTAL_MISMATCH,
                    'These parts would change the posted charge or a tax total. Adjust the split amounts or correct the tax first.',
                );
            }

            $transferGroup = (string) Str::uuid();
            $postingGroup = (string) Str::uuid();
            $date = $businessDate->toDateString();
            $this->reverseLine->post($actor, $source, $date, $transferGroup, $postingGroup);
            $written = [];

            foreach ($parts as $index => $part) {
                /** @var Folio $targetFolio */
                $targetFolio = $folios->get($part->folioId);
                $written = [...$written, ...($this->postFolioCharge)(
                    actor: $actor,
                    folio: $targetFolio,
                    code: $source->transactionCode,
                    description: $source->description,
                    quantity: 1,
                    unitAmount: Money::of($part->amount, $currency),
                    tax: $calculations[$index],
                    key: 'split:'.$source->id.':'.$index,
                    postingDate: $date,
                    source: $source->source,
                    serviceDate: $source->service_date->toDateString(),
                    transferGroupId: $transferGroup,
                    postingGroup: $postingGroup,
                    notes: $source->notes,
                )];
            }

            activity()
                ->performedOn($folio->reservation)
                ->causedBy($actor)
                ->event('folio.line_split')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $source->id,
                    'posting_group' => $postingGroup,
                    'transfer_group_id' => $transferGroup,
                    'reason' => trim($reason),
                    'parts' => count($parts),
                    'folio_ids' => array_map(static fn (SplitPartData $p): int => $p->folioId, $parts),
                    'posting_date' => $date,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio line split');

            return PostingResult::posted($written);
        });
    }

    /**
     * @param  iterable<FolioLine>  $originalTaxes
     * @param  list<TaxCalculationResult>  $parts
     */
    private function preservesAmounts(FolioLine $source, iterable $originalTaxes, array $parts): bool
    {
        $net = BigDecimal::zero();
        $remaining = [];

        foreach ($originalTaxes as $tax) {
            $code = $tax->transaction_code_id;
            $remaining[$code] = ($remaining[$code] ?? BigDecimal::zero())->plus($tax->amount);
        }

        foreach ($parts as $part) {
            if ($part->netAmount === null) {
                return false;
            }

            $net = $net->plus($part->netAmount->getAmount());

            foreach ($part->taxes as $tax) {
                $code = $tax->transactionCodeId;
                $remaining[$code] = ($remaining[$code] ?? BigDecimal::zero())->minus($tax->amount->getAmount());
            }
        }

        return $net->isEqualTo($source->amount) && array_all($remaining, static fn (BigDecimal $amount): bool => $amount->isZero());
    }
}
