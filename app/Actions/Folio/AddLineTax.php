<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\LineTaxes;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Appends exclusive taxes onto a posted charge line without mutating existing ledger lines.
 */
final class AddLineTax
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private LineTaxes $lineTaxes,
        private PostLineTax $postLineTax,
        private TaxCalculator $taxCalculator,
        private StayLedgerRepository $stays,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<int>  $taxIds
     */
    public function __invoke(User $actor, FolioLine $charge, array $taxIds, string $reason): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $charge->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        return DB::transaction(function () use ($actor, $charge, $taxIds, $reason): PostingResult {
            $propertyId = $charge->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $current = FolioLine::query()->where('property_id', $propertyId)->findOrFail($charge->id);
            $folio = Folio::query()->where('property_id', $propertyId)->lockForUpdate()->findOrFail($current->folio_id);

            $refusal = $this->lineTaxes->chargeRefusal($current, $folio);

            if ($refusal !== null) {
                return PostingResult::refused($refusal);
            }

            $ids = array_values(array_unique($taxIds));
            $chosen = Tax::query()->where('property_id', $propertyId)->whereKey($ids)->orderBy('id')->get();

            if ($ids === [] || $chosen->count() !== count($ids) || $chosen->contains(static fn (Tax $t): bool => ! $t->enabled)) {
                return PostingResult::refused(PostingResult::REFUSAL_TAX_NOT_AVAILABLE);
            }

            $liveCodes = $this->lineTaxes->liveTaxLines($current)->pluck('transaction_code_id')->all();

            if ($chosen->contains(static fn (Tax $t): bool => in_array($t->transaction_code_id, $liveCodes, true))) {
                return PostingResult::refused(PostingResult::REFUSAL_TAX_ALREADY_ON_LINE);
            }

            if ($chosen->contains(static fn (Tax $t): bool => $t->is_inclusive)) {
                return PostingResult::refused(PostingResult::REFUSAL_TAX_INCLUSIVE);
            }

            $folio->loadMissing('property.settings', 'reservation');
            $currency = $folio->property->settings?->currency;

            if ($currency === null) {
                return PostingResult::refused(PostingResult::REFUSAL_MISSING_PRICING_CONFIG);
            }

            $nationality = $this->stays->nationalityForLineSource($current->source_type, $current->source_id);
            $calculation = $this->taxCalculator->calculateWithTaxes(
                $folio->property,
                $chosen,
                Money::of((string) $current->amount, $currency),
                (string) $current->quantity,
                $nationality,
            );

            if (! $calculation->isCalculated()) {
                return PostingResult::refused((string) $calculation->refusalReason);
            }

            $date = $businessDate->toDateString();
            $postingGroup = (string) Str::uuid();
            $lines = [];

            foreach ($calculation->taxes as $component) {
                $earlier = FolioLine::query()
                    ->where('property_id', $propertyId)
                    ->where('parent_line_id', $current->id)
                    ->where('transaction_code_id', $component->transactionCodeId)
                    ->count();
                $key = 'tax-add:'.$current->id.':'.$component->taxId.':'.$earlier;
                $lines[] = ($this->postLineTax)($actor, $current, $component, $key, $date, $postingGroup);
            }

            activity()
                ->performedOn($folio->reservation)
                ->causedBy($actor)
                ->event('folio.line_tax_added')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $current->id,
                    'posting_group' => $postingGroup,
                    'reason' => trim($reason),
                    'tax_ids' => $ids,
                    'posting_date' => $date,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio line tax added');

            return PostingResult::posted($lines);
        });
    }
}
