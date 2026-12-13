<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\DayUseChargeQuote;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\NightChargeQuote;
use App\Services\Folio\OpenBusinessDate;

/**
 * Posts a day-use unit's block charge and taxes onto the open business date.
 * Idempotent per property via `dayuse:{unit_id}`.
 */
final class PostDayUseBlock
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private DayUseChargeQuote $dayUseChargeQuote,
        private NightChargeQuote $nightChargeQuote,
        private FolioRouter $folioRouter,
        private CreateFolio $createFolio,
        private PostFolioCharge $postFolioCharge,
        private StayLedgerRepository $stays,
    ) {}

    public function __invoke(?User $actor, BillableUnit $unit, string $postingDate, ?string $serviceDate = null): PostingResult
    {
        $propertyId = $unit->unitPropertyId();
        $key = 'dayuse:'.$unit->unitId();

        $existing = FolioLine::query()
            ->where('property_id', $propertyId)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing !== null) {
            return PostingResult::replayed([
                $existing,
                ...$existing->children()->orderBy('id')->get()->all(),
            ]);
        }

        $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

        if ($businessDate === null || $businessDate->toDateString() !== $postingDate) {
            return PostingResult::refused(
                PostingResult::REFUSAL_NO_BUSINESS_DATE,
                'An open business date is required to post a day-use block.',
            );
        }

        $block = $this->stays->dayUseBlockForUnit($unit->unitId());
        $code = TransactionCode::query()
            ->where('property_id', $propertyId)
            ->where('system_key', SystemTransactionCode::DayUseRevenue->value)
            ->where('active', true)
            ->first();

        if ($block === null || $code === null) {
            return PostingResult::refused(
                PostingResult::REFUSAL_MISSING_TRANSACTION_CODE,
                'Configure the Day use transaction code and block before posting.',
            );
        }

        $property = $unit->unitProperty();
        $quote = $this->dayUseChargeQuote->quote(
            $property,
            $this->nightChargeQuote->propertyTaxes($property),
            $unit,
            $block['amount'],
            $block['starts_at'],
            $block['ends_at'],
            $code,
            $this->stays->nationalityForUnit($unit),
        );

        if ($quote->isRefused()) {
            return PostingResult::refused((string) $quote->refusal);
        }

        if ($quote->taxRefusal() !== null) {
            return PostingResult::refused((string) $quote->taxRefusal());
        }

        $targets = [];

        foreach ($quote->charges as $charge) {
            $folio = $this->folioRouter->targetFor($unit, $charge->code, $charge->follows);

            if ($folio !== null) {
                $folio = Folio::query()->where('property_id', $propertyId)->lockForUpdate()->find($folio->id);

                if ($folio === null || $folio->status !== FolioStatus::Open) {
                    return PostingResult::refused(
                        PostingResult::REFUSAL_FOLIO_NOT_OPEN,
                        'The target folio is closed. Reopen it before posting.',
                    );
                }
            }

            $targets[$charge->key] = $folio;
        }

        $unitFolio = null;
        $lines = [];

        foreach ($quote->charges as $charge) {
            $folio = $targets[$charge->key] ?? $unitFolio ??= ($this->createFolio)($unit->unitReservation(), $unit);
            array_push($lines, ...($this->postFolioCharge)(
                $actor,
                $folio,
                $charge->code,
                $charge->description,
                1,
                $charge->unitAmount,
                $charge->tax,
                $charge->key,
                $postingDate,
                $unit->asModel(),
                $charge->lineAmount,
                serviceDate: $serviceDate ?? $block['date'],
            ));
        }

        return PostingResult::posted($lines);
    }
}
