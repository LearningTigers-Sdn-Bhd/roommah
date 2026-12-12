<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\ChargeItem;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\OpenBusinessDate;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Posts scheduled unit add-ons whose service_date matches the property's open business date.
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

    public function post(?User $actor, Property $property, int $addOnId, ?CarbonImmutable $expectedBusinessDate = null): PostingResult
    {
        $key = 'addon:'.$addOnId;

        try {
            return DB::transaction(fn (): PostingResult => $this->postOne($actor, $property, $addOnId, $key, $expectedBusinessDate));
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
    ): PostingResult {
        $locked = $this->stays->lockAddOnWithUnit($addOnId);

        if ($locked === null) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        $unit = $locked['unit'];
        $addOn = $locked['addOn'];

        if ($unit->unitPropertyId() !== $property->id || ! $unit->unitIsCheckedIn()) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        $replayed = $this->replayExisting($property->id, $key);

        if ($replayed !== null) {
            return $replayed;
        }

        if ($addOn->addOnFolioLineId() !== null) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        $businessDate = $this->openBusinessDate->lockForProperty($property->id);

        if ($businessDate === null || ($expectedBusinessDate !== null && ! $businessDate->isSameDay($expectedBusinessDate))) {
            return PostingResult::refused(
                PostingResult::REFUSAL_NO_BUSINESS_DATE,
                'No open business date is available to post this scheduled add-on.',
            );
        }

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

        if ($code === null || $code->kind !== TransactionKind::Charge) {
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

        $folio = $this->folioRouter->targetFor($unit, $code);

        if ($folio !== null) {
            $folio = Folio::query()->lockForUpdate()->find($folio->id);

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
            key: $key,
            postingDate: $businessDate->toDateString(),
            source: $addOn->asModel(),
            serviceDate: $effectiveServiceDate,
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
