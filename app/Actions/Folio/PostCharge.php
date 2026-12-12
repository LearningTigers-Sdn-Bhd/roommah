<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Data\Folio\NewChargeData;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\BillableAddOn;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Folio\ServiceDateRange;
use App\Services\Staff\StaffProperties;
use Brick\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PostCharge
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FolioRouter $folioRouter,
        private TaxCalculator $taxCalculator,
        private CreateFolio $createFolio,
        private PostFolioCharge $postFolioCharge,
        private StayLedgerRepository $stays,
        private ServiceDateRange $serviceDateRange,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(?User $actor, BillableUnit $unit, NewChargeData $data): PostingResult
    {
        $key = $data->unitAddOnId === null
            ? ($data->idempotencyKey ?? 'manual:'.Str::uuid())
            : 'addon:'.$data->unitAddOnId;

        if ($actor !== null && ! $this->staffProperties->mayWorkAt($actor, $unit->unitPropertyId())) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        if (! $data->hasValidIdempotencyKey()) {
            return PostingResult::refused(PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID);
        }

        try {
            return DB::transaction(fn (): PostingResult => $this->post($actor, $unit, $data, $key));
        } catch (UniqueConstraintViolationException) {
            return $this->replayExisting($unit->unitPropertyId(), $unit->unitReservationId(), $key)
                ?? PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }
    }

    private function post(?User $actor, BillableUnit $unit, NewChargeData $data, string $key): PostingResult
    {
        $locked = $this->stays->lockUnit($unit->unitId());
        $propertyId = $locked->unitPropertyId();

        if ($propertyId !== $unit->unitPropertyId()) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        $replayed = $this->replayExisting($propertyId, $locked->unitReservationId(), $key);

        if ($replayed !== null) {
            return $replayed;
        }

        $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

        if ($businessDate === null) {
            return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
        }

        if (! $locked->unitIsCheckedIn() && ! $locked->unitIsCheckedOut()) {
            return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        [$item, $code] = $this->resolveCharge($propertyId, $data);

        if ($code === null || $code->kind !== TransactionKind::Charge) {
            return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        if ($data->quantity < 1 || $data->quantity > 999) {
            return PostingResult::refused(PostingResult::REFUSAL_QUANTITY_INVALID);
        }

        if (! $data->hasValidAmount()) {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        $property = $locked->unitProperty();
        $currency = $property->settings?->currency;

        if ($currency === null) {
            return PostingResult::refused(PostingResult::REFUSAL_MISSING_PRICING_CONFIG, 'Configure the property currency before posting charges.');
        }
        $unitAmount = Money::of($data->unitAmount, $currency);

        if ($item !== null) {
            $default = $item->default_amount === null ? null : Money::of($item->default_amount, $currency);

            if (! $item->allow_override && ($default === null || ! $unitAmount->isEqualTo($default))) {
                return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED);
            }
        }

        if ($data->serviceDate !== null && ! $this->serviceDateRange->allows($property, $locked->unitReservation(), $businessDate, $data->serviceDate)) {
            return PostingResult::refused(PostingResult::REFUSAL_SERVICE_DATE_INVALID);
        }

        [$folio, $folioRefusal] = $this->resolveTargetFolio($locked, $code, $data);

        if ($folioRefusal !== null) {
            return PostingResult::refused($folioRefusal);
        }

        $entered = $unitAmount->multipliedBy($data->quantity);
        $nationality = $this->stays->nationalityForUnit($locked);
        $tax = $this->calculateTaxes($property, $code, $entered, $data, $nationality);

        if ($tax === null) {
            return PostingResult::refused(PostingResult::REFUSAL_TAX_NOT_AVAILABLE);
        }

        if (! $tax->isCalculated()) {
            return PostingResult::refused((string) $tax->refusalReason);
        }

        if ($entered->getAmount()->isGreaterThan('9999999999.99')
            || array_any($tax->taxes, static fn ($tax): bool => $tax->amount->getAmount()->isGreaterThan('9999999999.99'))) {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        $addOn = $data->unitAddOnId === null ? null : $this->stays->lockAddOnForUnit($locked->unitId(), $data->unitAddOnId);

        if ($data->unitAddOnId !== null && $addOn === null) {
            return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        $folio ??= ($this->createFolio)($locked->unitReservation(), $locked);

        $description = filled($data->description)
            ? trim((string) $data->description)
            : ($item->name ?? $code->name);

        $lines = ($this->postFolioCharge)(
            actor: $actor,
            folio: $folio,
            code: $code,
            description: $description,
            quantity: $data->quantity,
            unitAmount: $unitAmount,
            tax: $tax,
            key: $key,
            postingDate: $businessDate->toDateString(),
            source: $addOn instanceof BillableAddOn ? $addOn->asModel() : $locked->asModel(),
            serviceDate: $data->serviceDate, notes: $data->notes, manualBatchId: $data->manualBatchId,
        );

        $charge = $lines[0];

        if ($addOn instanceof BillableAddOn) {
            $addOn->markPostedToLine($charge->id);
        }

        activity()->performedOn($locked->unitReservation()->asModel())->causedBy($actor)->event('folio.charge_posted')
            ->withProperties([
                'property_id' => $propertyId,
                'reservation_unit_id' => $locked->unitId(),
                'folio_id' => $folio->id,
                'folio_line_id' => $charge->id,
                'posting_group' => $charge->posting_group,
                'transaction_code_id' => $code->id,
                'quantity' => $data->quantity,
                'unit_amount' => $charge->unit_amount,
                'amount' => $charge->amount,
                'tax_lines' => count($lines) - 1,
                'unit_add_on_id' => $addOn?->addOnId(),
                'posting_date' => $charge->posting_date->toDateString(),
                'service_date' => $charge->service_date->toDateString(),
            ])
            ->tap(static function (Activity $activity) use ($propertyId): void {
                $activity->property_id = $propertyId;
            })
            ->log('Charge posted to folio');

        return PostingResult::posted($lines);
    }

    private function replayExisting(int $propertyId, int $reservationId, string $key): ?PostingResult
    {
        $existing = FolioLine::query()->where('property_id', $propertyId)->where('idempotency_key', $key)->with('folio')->first();

        if ($existing === null) {
            return null;
        }

        if ($existing->folio->reservation_id !== $reservationId) {
            return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        return PostingResult::replayed([$existing, ...$existing->children()->orderBy('id')->get()->all()]);
    }

    /**
     * @return array{0: ChargeItem|null, 1: TransactionCode|null}
     */
    private function resolveCharge(int $propertyId, NewChargeData $data): array
    {
        if ($data->chargeItemId !== null) {
            $item = ChargeItem::query()
                ->where('property_id', $propertyId)
                ->where('active', true)
                ->with('transactionCode')
                ->find($data->chargeItemId);

            return [$item, $item?->transactionCode];
        }

        if ($data->transactionCodeId !== null) {
            $code = TransactionCode::query()
                ->where('property_id', $propertyId)
                ->where('active', true)
                ->find($data->transactionCodeId);

            return [null, $code];
        }

        return [null, null];
    }

    /**
     * @return array{0: Folio|null, 1: string|null}
     */
    private function resolveTargetFolio(BillableUnit $locked, TransactionCode $code, NewChargeData $data): array
    {
        if ($data->folioId !== null) {
            $folio = Folio::query()
                ->where('property_id', $locked->unitPropertyId())
                ->lockForUpdate()
                ->find($data->folioId);

            if ($folio === null || $folio->reservation_id !== $locked->unitReservationId()) {
                return [null, PostingResult::REFUSAL_CHARGE_NOT_FOUND];
            }

            if ($folio->type === FolioType::Unit && $folio->reservation_unit_id !== $locked->unitId()) {
                return [null, PostingResult::REFUSAL_UNIT_NOT_ON_FOLIO];
            }
        } elseif ($data->ownFolio) {
            $folio = $this->folioRouter->unitFolio($locked);
            $folio = $folio === null ? null : Folio::query()->lockForUpdate()->find($folio->id);
        } else {
            $folio = $this->folioRouter->targetFor($locked, $code);
            $folio = $folio === null ? null : Folio::query()->lockForUpdate()->find($folio->id);
        }

        if ($folio !== null && $folio->status !== FolioStatus::Open) {
            return [null, PostingResult::REFUSAL_FOLIO_NOT_OPEN];
        }

        return [$folio, null];
    }

    private function calculateTaxes(
        Property $property,
        TransactionCode $code,
        Money $entered,
        NewChargeData $data,
        ?string $nationality,
    ): ?TaxCalculationResult {
        if ($data->taxIds === null) {
            return $this->taxCalculator->calculate($property, $code, $entered, (string) $data->quantity, $nationality);
        }

        $uniqueIds = array_values(array_unique($data->taxIds));
        $chosen = $property->taxes()->whereKey($uniqueIds)->get();

        if ($chosen->count() !== count($uniqueIds)) {
            return null;
        }

        return $this->taxCalculator->calculateWithTaxes($property, $chosen, $entered, (string) $data->quantity, $nationality);
    }
}
