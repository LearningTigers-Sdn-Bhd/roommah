<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Folio\CreateFolio;
use App\Data\Payments\NewPaymentData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\User;
use App\Services\Folio\Contracts\BillableReservation;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Folio\ServiceDateRange;
use App\Services\Payments\PaymentQuote;
use App\Services\Staff\StaffProperties;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Records a payment (and optional surcharge + surcharge tax + receipt number) atomically on a folio or unit.
 * Creates the unit's folio on first qualifying payment when given a unit without a folio.
 */
final class RecordPayment
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private PaymentQuote $paymentQuote,
        private CreateFolio $createFolio,
        private WritePaymentLedger $writeLedger,
        private FolioRouter $folioRouter,
        private ServiceDateRange $serviceDateRange,
        private StayLedgerRepository $stays,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(
        ?User $actor,
        BillableReservation $reservation,
        ?Folio $folio,
        ?BillableUnit $unit,
        NewPaymentData $data,
    ): PaymentResult {
        if (($folio === null) === ($unit === null)) {
            throw new InvalidArgumentException('Record a payment on a folio or on a unit, not both and not neither.');
        }

        $propertyId = $reservation->reservationPropertyId();

        if ($actor !== null && ! $this->staffProperties->mayWorkAt($actor, $propertyId)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $key = 'payment:'.$data->idempotencyKey;

        try {
            return DB::transaction(fn (): PaymentResult => $this->record($actor, $reservation, $folio, $unit, $data, $key));
        } catch (UniqueConstraintViolationException) {
            return $this->replayExisting($propertyId, $reservation->reservationId(), $key, $folio?->id, $unit?->unitId())
                ?? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }
    }

    private function record(
        ?User $actor,
        BillableReservation $reservation,
        ?Folio $folio,
        ?BillableUnit $unit,
        NewPaymentData $data,
        string $key,
    ): PaymentResult {
        $propertyId = $reservation->reservationPropertyId();
        $lockedUnit = null;
        $target = null;

        if ($unit !== null) {
            $lockedUnit = $this->stays->lockUnit($unit->unitId());

            if ($lockedUnit->unitPropertyId() !== $propertyId || $lockedUnit->unitReservationId() !== $reservation->reservationId()) {
                return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
            }
        }

        $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

        if ($businessDate === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_NO_BUSINESS_DATE);
        }

        if ($folio !== null) {
            $target = Folio::query()->where('property_id', $propertyId)->lockForUpdate()->find($folio->id);

            if ($target === null || $target->reservation_id !== $reservation->reservationId()) {
                return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
            }
        } elseif ($lockedUnit !== null) {
            $target = Folio::query()
                ->where('property_id', $propertyId)
                ->where('reservation_unit_id', $lockedUnit->unitId())
                ->where('type', FolioType::Unit->value)
                ->where('status', '!=', FolioStatus::Voided->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();
        }

        $replayed = $this->replayExisting($propertyId, $reservation->reservationId(), $key, $target?->id, $lockedUnit?->unitId());

        if ($replayed !== null) {
            return $replayed;
        }

        if ($target !== null && $target->status !== FolioStatus::Open) {
            return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if ($data->purpose === PaymentPurpose::SecurityDeposit && $target !== null && $target->type !== FolioType::Unit) {
            return PaymentResult::refused(PaymentResult::REFUSAL_DEPOSIT_ON_UNIT_ONLY);
        }

        if ($target !== null && $target->type === FolioType::ThirdParty && $data->purpose !== PaymentPurpose::Settlement) {
            return PaymentResult::refused(PaymentResult::REFUSAL_PURPOSE_NOT_OFFERED);
        }

        if ($data->purpose === PaymentPurpose::Advance
            && ! $data->guestPaysTaxes
            && ! $data->paysUnitFolioCharges
            && $this->roomsGoToMaster($reservation, $lockedUnit, $target)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_ADVANCE_ON_MASTER);
        }

        $property = $reservation->reservationProperty();
        $nationality = $this->stays->bookerNationalityCode($reservation->reservationId());
        [$method, $quote] = $this->paymentQuote->forRecording($property, $nationality, $data);

        if ($method === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
        }

        if ($quote->refusal === PaymentResult::REFUSAL_AMOUNT_INVALID) {
            return PaymentResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        $reference = filled($data->reference) ? trim((string) $data->reference) : null;

        if ($method->requires_reference && $reference === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_REFERENCE_REQUIRED);
        }

        if ($quote->isRefused()) {
            return PaymentResult::refused((string) $quote->refusal);
        }

        if ($data->serviceDate !== null && ! $this->serviceDateRange->allows($property, $reservation, $businessDate, $data->serviceDate)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_SERVICE_DATE_INVALID);
        }

        $postingDate = $businessDate->toDateString();
        $serviceDate = $data->serviceDate ?? $postingDate;
        $receivedOn = $data->receivedOn ?? $serviceDate;

        if ($receivedOn > $postingDate) {
            return PaymentResult::refused(PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE);
        }

        $target ??= ($this->createFolio)($reservation, $lockedUnit);

        return ($this->writeLedger)($actor, $reservation, $property, $target, $method, $quote, $data, $key, $reference, $postingDate, $serviceDate, $receivedOn);
    }

    private function replayExisting(int $propertyId, int $reservationId, string $key, ?int $folioId, ?int $unitId): ?PaymentResult
    {
        $existing = FolioLine::query()->where('property_id', $propertyId)->where('idempotency_key', $key)->first();

        if ($existing === null) {
            return null;
        }

        $payment = Payment::query()->where('property_id', $propertyId)->where('folio_line_id', $existing->id)->with('folio')->first();

        return $payment === null
            || $payment->folio->reservation_id !== $reservationId
            || ($folioId !== null && $payment->folio_id !== $folioId)
            || ($unitId !== null && ($payment->folio->type !== FolioType::Unit || $payment->folio->reservation_unit_id !== $unitId))
            ? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND)
            : PaymentResult::replayed($payment);
    }

    private function roomsGoToMaster(BillableReservation $reservation, ?BillableUnit $lockedUnit, ?Folio $target): bool
    {
        if ($target !== null && $target->type !== FolioType::Unit) {
            return false;
        }

        $unit = $lockedUnit ?? ($target?->reservation_unit_id !== null
            ? $this->stays->findUnitForReservation($reservation->reservationId(), $target->reservation_unit_id)
            : null);

        return $unit !== null && $this->folioRouter->roomChargesGoToMaster($unit);
    }
}
