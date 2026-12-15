<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\Folio\Contracts\AuditingDate;
use App\Services\Folio\Contracts\BillableNight;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\NightChargeQuote;
use App\Services\Folio\NightInclusions;
use App\Services\Folio\NightQuote;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Folio\QuotedDiscount;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Posts one unit night's room charge, discounts, and taxes on the open or explicitly claimed date.
 * Idempotent per property via `night:{unit_night_id}`. Refuses closed/future/pre-go-live dates,
 * ineligible stay states, closed target folios, and missing pricing or transaction code configuration.
 */
final class PostRoomCharges
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FirstBusinessDate $firstBusinessDate,
        private NightChargeQuote $nightChargeQuote,
        private FolioRouter $folioRouter,
        private PostNightLines $postNightLines,
        private StayLedgerRepository $stays,
    ) {}

    public function __invoke(?User $actor, BillableUnit $unit, CarbonImmutable $date, ?AuditingDate $audit = null, ?NightInclusions $rules = null): PostingResult
    {
        try {
            return DB::transaction(fn (): PostingResult => $this->post($actor, $unit, $date, $audit, $rules));
        } catch (ActionRefused $refused) {
            return PostingResult::refused($refused->errorCode, $refused->getMessage());
        } catch (UniqueConstraintViolationException) {
            $night = $this->stays->findNightForUnit($unit->unitId(), $date);

            if ($night !== null) {
                $replayed = $this->replayExisting($unit->unitPropertyId(), 'night:'.$night->nightId());

                if ($replayed !== null) {
                    return $replayed;
                }
            }

            return PostingResult::refused(PostingResult::REFUSAL_NIGHT_NOT_FOUND);
        }
    }

    private function post(?User $actor, BillableUnit $unit, CarbonImmutable $date, ?AuditingDate $audit, ?NightInclusions $rules): PostingResult
    {
        $propertyId = $unit->unitPropertyId();
        $locked = $this->stays->lockUnit($propertyId, $unit->unitId());

        if ($locked === null) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        $businessDate = $this->openBusinessDate->lockForProperty($propertyId, $audit);

        if ($businessDate === null || $date->startOfDay()->gt($businessDate)) {
            return PostingResult::refused(
                PostingResult::REFUSAL_NO_BUSINESS_DATE,
                'No open business date covers this posting date. Open the business date before posting room charges.',
            );
        }

        $goLive = $this->firstBusinessDate->date($locked->unitProperty());

        if ($goLive !== null && $date->startOfDay()->lt($goLive)) {
            return PostingResult::refused(
                PostingResult::REFUSAL_NIGHT_BEFORE_GO_LIVE,
                'This night falls before the property go-live date and cannot be charged automatically.',
            );
        }

        $earlierNight = $date->startOfDay()->lt($businessDate);

        if (! $locked->unitIsCheckedIn() && ! ($earlierNight && $locked->unitIsCheckedOut())) {
            return PostingResult::refused(
                PostingResult::REFUSAL_UNIT_NOT_POSTABLE,
                'Only checked-in stays (or checked-out stays for earlier missed nights) can receive room charges.',
            );
        }

        $night = $this->stays->findNightForUnit($locked->unitId(), $date);

        if ($night === null) {
            return PostingResult::refused(PostingResult::REFUSAL_NIGHT_NOT_FOUND, 'No scheduled night exists for this stay on that date.');
        }

        return $this->replayExisting($propertyId, 'night:'.$night->nightId())
            ?? $this->quoteNight($actor, $locked, $night, $businessDate, $audit, $rules);
    }

    private function quoteNight(?User $actor, BillableUnit $locked, BillableNight $night, CarbonImmutable $businessDate, ?AuditingDate $audit, ?NightInclusions $rules): PostingResult
    {
        $property = $locked->unitProperty();
        $propertyId = $locked->unitPropertyId();
        $date = $night->nightDate();

        if ($property->settings === null) {
            return PostingResult::refused(
                PostingResult::REFUSAL_MISSING_PRICING_CONFIG,
                'Property currency settings are missing. Configure property settings before posting room charges.',
            );
        }

        $roomCode = $this->systemCode($propertyId, SystemTransactionCode::RoomRevenue);

        if ($roomCode === null) {
            return PostingResult::refused(
                PostingResult::REFUSAL_MISSING_TRANSACTION_CODE,
                'The property is missing its Room revenue system transaction code. Seed or restore catalogues before posting.',
            );
        }

        $firstNight = ! $this->stays->hasEarlierNight($locked->unitId(), $date);
        $quote = $this->nightChargeQuote->quote(
            $property,
            $this->nightChargeQuote->propertyTaxes($property),
            $locked,
            $night,
            $firstNight,
            $roomCode,
            $this->stays->nationalityForUnit($locked),
            rules: $rules,
        );

        if ($quote->isRefused()) {
            return PostingResult::refused((string) $quote->refusal);
        }

        if ($quote->taxRefusal() !== null) {
            return PostingResult::refused((string) $quote->taxRefusal());
        }

        return $this->postQuote($actor, $locked, $night, $quote, $businessDate, $audit);
    }

    private function postQuote(?User $actor, BillableUnit $locked, BillableNight $night, NightQuote $quote, CarbonImmutable $businessDate, ?AuditingDate $audit): PostingResult
    {
        $propertyId = $locked->unitPropertyId();
        $stayDiscountCode = $this->systemCode($propertyId, SystemTransactionCode::Discount);
        $needsStayDiscountCode = collect($quote->charges)
            ->flatMap(static fn ($charge): array => $charge->discounts)
            ->contains(static fn (QuotedDiscount $discount): bool => $discount->transactionCodeId === null);

        if ($needsStayDiscountCode && $stayDiscountCode === null) {
            return PostingResult::refused(
                PostingResult::REFUSAL_MISSING_TRANSACTION_CODE,
                'The property is missing its Discount system transaction code required for stay discounts.',
            );
        }

        $targets = [];

        foreach ($quote->charges as $charge) {
            $folio = $this->folioRouter->targetFor($locked, $charge->code, $charge->follows);

            if ($folio !== null) {
                $folio = Folio::query()->where('property_id', $propertyId)->lockForUpdate()->find($folio->id);

                if ($folio === null || $folio->status !== FolioStatus::Open) {
                    return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN, 'The target folio is closed. Reopen it before posting.');
                }
            }

            $targets[$charge->key] = $folio;
        }

        $date = $night->nightDate();
        $description = $date->lt($businessDate)
            ? (string) __(':description · night of :date', ['description' => $quote->charges[0]->description, 'date' => $date->translatedFormat('j M')])
            : null;

        $lines = ($this->postNightLines)(
            $actor,
            $locked,
            $night,
            $quote,
            $targets,
            $businessDate->toDateString(),
            $stayDiscountCode?->id,
            $description,
            $audit,
        );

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

    private function systemCode(int $propertyId, SystemTransactionCode $key): ?TransactionCode
    {
        return TransactionCode::query()
            ->where('property_id', $propertyId)
            ->where('system_key', $key->value)
            ->where('active', true)
            ->first();
    }
}
