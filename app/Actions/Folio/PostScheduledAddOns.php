<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\AuditingDate;
use App\Services\Folio\Contracts\BillableAddOn;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\OpenBusinessDate;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Posts scheduled unit add-ons on the open date or, for individual postings, an explicitly claimed date.
 * Each add-on posts in its own transaction with its unit locked and property-scoped key `addon:{id}`.
 */
final class PostScheduledAddOns
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FolioRouter $folioRouter,
        private TaxCalculator $taxCalculator,
        private CreateFolio $createFolio,
        private PostFolioCharge $postFolioCharge,
        private StayLedgerRepository $stays,
    ) {}

    /**
     * @return array<int, PostingResult>
     */
    public function __invoke(?User $actor, Property $property, CarbonImmutable $date): array
    {
        $businessDate = $this->openBusinessDate->lockForProperty($property->id);

        if ($businessDate === null || ! $businessDate->isSameDay($date)) {
            return [];
        }

        $results = [];

        foreach ($this->stays->scheduledAddOnIdsForProperty($property->id, $date) as $addOnId) {
            $results[$addOnId] = $this->post($actor, $property, $addOnId, $businessDate);
        }

        return $results;
    }

    public function post(
        ?User $actor,
        Property $property,
        int $addOnId,
        ?CarbonImmutable $expectedBusinessDate = null,
        ?AuditingDate $audit = null,
    ): PostingResult {
        $key = 'addon:'.$addOnId;

        try {
            return DB::transaction(fn (): PostingResult => $this->postOne($actor, $property, $addOnId, $key, $expectedBusinessDate, $audit));
        } catch (UniqueConstraintViolationException) {
            return $this->replayExisting($property->id, $key)
                ?? PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }
    }

    private function postOne(
        ?User $actor,
        Property $property,
        int $addOnId,
        string $key,
        ?CarbonImmutable $expectedBusinessDate,
        ?AuditingDate $audit,
    ): PostingResult {
        $locked = $this->stays->lockAddOnWithUnit($property->id, $addOnId);

        if ($locked === null) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        $unit = $locked['unit'];
        $addOn = $locked['addOn'];

        if (! $unit->unitIsCheckedIn()) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        $businessDate = $this->openBusinessDate->lockForProperty($property->id, $audit);

        if ($businessDate === null || ($expectedBusinessDate !== null && ! $businessDate->isSameDay($expectedBusinessDate))) {
            return PostingResult::refused(
                PostingResult::REFUSAL_NO_BUSINESS_DATE,
                'No open business date is available to post this scheduled add-on.',
            );
        }

        if ($audit !== null && ! $addOn->addOnServiceDate()?->lte($businessDate)) {
            return PostingResult::refused(PostingResult::REFUSAL_SERVICE_DATE_INVALID);
        }

        $replayed = $this->replayExisting($property->id, $key);

        if ($replayed !== null) {
            return $replayed;
        }

        if ($addOn->addOnFolioLineId() !== null) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        return $this->quote($actor, $property, $unit, $addOn, $businessDate, $audit);
    }

    private function quote(?User $actor, Property $property, BillableUnit $unit, BillableAddOn $addOn, CarbonImmutable $businessDate, ?AuditingDate $audit): PostingResult
    {
        if ($property->settings === null) {
            return PostingResult::refused(
                PostingResult::REFUSAL_MISSING_PRICING_CONFIG,
                'Property currency settings are missing. Configure property settings before posting add-ons.',
            );
        }

        $item = ChargeItem::query()
            ->where('property_id', $property->id)
            ->with('transactionCode')
            ->find($addOn->addOnChargeItemId());

        $code = $item?->transactionCode;

        if ($code === null || $code->property_id !== $property->id || $code->kind !== TransactionKind::Charge) {
            return PostingResult::refused(
                PostingResult::REFUSAL_MISSING_TRANSACTION_CODE,
                'The add-on charge item is missing a valid charge transaction code.',
            );
        }

        $unitAmount = Money::of($addOn->addOnUnitAmount(), $property->settings->currency);
        $tax = $this->taxCalculator->calculate(
            $property,
            $code,
            $unitAmount->multipliedBy($addOn->addOnQuantity()),
            (string) $addOn->addOnQuantity(),
            $this->stays->nationalityForUnit($unit),
        );

        if (! $tax->isCalculated()) {
            return PostingResult::refused((string) $tax->refusalReason);
        }

        return $this->write($actor, $unit, $addOn, $code, $unitAmount, $tax, $businessDate, $audit);
    }

    private function write(
        ?User $actor,
        BillableUnit $unit,
        BillableAddOn $addOn,
        TransactionCode $code,
        Money $unitAmount,
        TaxCalculationResult $tax,
        CarbonImmutable $businessDate,
        ?AuditingDate $audit,
    ): PostingResult {
        $folio = $this->folioRouter->targetFor($unit, $code);

        if ($folio !== null) {
            $folio = Folio::query()->where('property_id', $unit->unitPropertyId())->lockForUpdate()->find($folio->id);

            if ($folio === null || $folio->status !== FolioStatus::Open) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN, 'The target folio is closed. Reopen it before posting.');
            }
        }

        $folio ??= ($this->createFolio)($unit->unitReservation(), $unit);
        $serviceDate = $addOn->addOnServiceDate();
        $effectiveServiceDate = ($serviceDate !== null && $serviceDate->lte($businessDate))
            ? $serviceDate->toDateString()
            : $businessDate->toDateString();

        $lines = ($this->postFolioCharge)(
            actor: $actor,
            folio: $folio,
            code: $code,
            description: $addOn->addOnDescription(),
            quantity: $addOn->addOnQuantity(),
            unitAmount: $unitAmount,
            tax: $tax,
            key: 'addon:'.$addOn->addOnId(),
            postingDate: $businessDate->toDateString(),
            source: $addOn->asModel(),
            serviceDate: $effectiveServiceDate,
            audit: $audit,
        );

        $addOn->markPostedToLine($lines[0]->id);

        return PostingResult::posted($lines);
    }

    private function replayExisting(int $propertyId, string $key): ?PostingResult
    {
        $existing = FolioLine::query()
            ->where('property_id', $propertyId)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing === null) {
            return null;
        }

        return PostingResult::replayed([
            $existing,
            ...$existing->children()->orderBy('id')->get()->all(),
        ]);
    }
}
