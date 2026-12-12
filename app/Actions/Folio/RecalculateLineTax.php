<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Folio\FolioStatus;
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
 * Reverses live tax lines of a posted charge and appends recalculated tax lines using current tax rules
 * and unit nationality, preserving the original service_date. Refuses if net amount would change or taxes are unchanged.
 */
final class RecalculateLineTax
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private LineTaxes $lineTaxes,
        private ReverseLine $reverseLine,
        private PostLineTax $postLineTax,
        private TaxCalculator $taxCalculator,
        private StayLedgerRepository $stays,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, FolioLine $charge, string $reason): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $charge->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        return DB::transaction(function () use ($actor, $charge, $reason): PostingResult {
            $propertyId = $charge->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $current = FolioLine::query()->where('property_id', $propertyId)->with('transactionCode')->findOrFail($charge->id);
            $live = $this->lineTaxes->liveTaxLines($current);

            $folioIds = array_values(array_unique([$current->folio_id, ...$live->pluck('folio_id')->all()]));
            sort($folioIds);

            $folios = Folio::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $folioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $folio = $folios->get($current->folio_id);

            if (! $folio instanceof Folio) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $refusal = $this->lineTaxes->chargeRefusal($current, $folio);

            if ($refusal !== null) {
                return PostingResult::refused($refusal);
            }

            foreach ($folios as $affectedFolio) {
                if ($affectedFolio->status !== FolioStatus::Open) {
                    return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                }
            }

            $folio->loadMissing('property.settings', 'reservation');
            $currency = $folio->property->settings?->currency;

            if ($currency === null) {
                return PostingResult::refused(PostingResult::REFUSAL_MISSING_PRICING_CONFIG);
            }

            $nationality = $this->stays->nationalityForLineSource($current->source_type, $current->source_id);
            $calculation = $this->taxCalculator->calculate(
                $folio->property,
                $current->transactionCode,
                $this->lineTaxes->enteredAmount($current, $currency),
                (string) $current->quantity,
                $nationality,
            );

            if (! $calculation->isCalculated() || $calculation->netAmount === null) {
                return PostingResult::refused((string) ($calculation->refusalReason ?? PostingResult::REFUSAL_TAX_NOT_AVAILABLE));
            }

            if (! $calculation->netAmount->isEqualTo((string) $current->amount)) {
                return PostingResult::refused(PostingResult::REFUSAL_NET_AMOUNT_CHANGED);
            }

            $before = $live->mapWithKeys(static fn (FolioLine $tl): array => [$tl->transaction_code_id => Money::of((string) $tl->amount, $currency)]);
            $after = collect($calculation->taxes)->mapWithKeys(static fn ($c): array => [$c->transactionCodeId => $c->amount]);

            if ($before->count() === $after->count()
                && $after->every(static fn (Money $amt, int $codeId): bool => $before->has($codeId) && $before->get($codeId)->isEqualTo($amt))) {
                return PostingResult::refused(PostingResult::REFUSAL_TAX_UNCHANGED);
            }

            $taxFolioMap = $live->pluck('folio_id', 'transaction_code_id')->all();
            $date = $businessDate->toDateString();
            $postingGroup = (string) Str::uuid();
            $lines = [];

            foreach ($live as $taxLine) {
                $lines = [...$lines, ...$this->reverseLine->post($actor, $taxLine, $date, null, $postingGroup)];
            }

            $run = 0;

            while (FolioLine::query()
                ->where('property_id', $propertyId)
                ->where('parent_line_id', $current->id)
                ->where('idempotency_key', 'like', 'tax-recalc:'.$current->id.':'.$run.':%')
                ->exists()) {
                $run++;
            }

            foreach ($calculation->taxes as $component) {
                $targetFolioId = isset($taxFolioMap[$component->transactionCodeId]) ? (int) $taxFolioMap[$component->transactionCodeId] : $current->folio_id;
                $lines[] = ($this->postLineTax)(
                    $actor,
                    $current,
                    $component,
                    'tax-recalc:'.$current->id.':'.$run.':tax:'.$component->taxId,
                    $date,
                    $postingGroup,
                    $targetFolioId,
                );
            }

            activity()
                ->performedOn($folio->reservation)
                ->causedBy($actor)
                ->event('folio.line_tax_recalculated')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $current->id,
                    'posting_group' => $postingGroup,
                    'reason' => trim($reason),
                    'posting_date' => $date,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio line tax recalculated');

            return PostingResult::posted($lines);
        });
    }
}
