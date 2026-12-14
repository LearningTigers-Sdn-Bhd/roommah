<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\WritePaymentLedger;
use App\Data\Payments\NewPaymentData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Payments\PaymentQuote;
use App\Services\Staff\StaffProperties;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Records a payment (with its optional surcharge, tax and receipt number) on the event folio. A payment lands on the
 * business date; a security deposit has no unit folio to sit on, so it is refused. A repeated key replays the payment.
 */
final class RecordEventPayment
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private PaymentQuote $paymentQuote,
        private WritePaymentLedger $writeLedger,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, Event $event, Folio $folio, NewPaymentData $data): PaymentResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $event->property_id)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $key = 'payment:'.$data->idempotencyKey;

        try {
            return DB::transaction(fn (): PaymentResult => $this->record($actor, $event, $folio, $data, $key));
        } catch (UniqueConstraintViolationException) {
            return $this->replayExisting($event->property_id, $folio->id, $key)
                ?? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }
    }

    private function record(User $actor, Event $event, Folio $folio, NewPaymentData $data, string $key): PaymentResult
    {
        $propertyId = $event->property_id;
        $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

        if ($businessDate === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $target = Folio::query()
            ->where('property_id', $propertyId)
            ->where('event_id', $event->id)
            ->with('property.settings')
            ->lockForUpdate()
            ->find($folio->id);

        if ($target === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }

        $replayed = $this->replayExisting($propertyId, $target->id, $key);

        if ($replayed !== null) {
            return $replayed;
        }

        if ($target->status !== FolioStatus::Open) {
            return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if ($data->purpose === PaymentPurpose::SecurityDeposit) {
            return PaymentResult::refused(PaymentResult::REFUSAL_DEPOSIT_ON_UNIT_ONLY);
        }

        $current = Event::query()->where('property_id', $propertyId)->with('payerGuest')->findOrFail($event->id);
        [$method, $quote] = $this->paymentQuote->forRecording($target->property, $current->payerGuest?->nationality_code, $data);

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

        $postingDate = $businessDate->toDateString();
        $receivedOn = $data->receivedOn ?? $postingDate;

        if ($receivedOn > $postingDate) {
            return PaymentResult::refused(PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE);
        }

        return ($this->writeLedger)($actor, $current, $target->property, $target, $method, $quote, $data, $key, $reference, $postingDate, $postingDate, $receivedOn);
    }

    private function replayExisting(int $propertyId, int $folioId, string $key): ?PaymentResult
    {
        $line = FolioLine::query()->where('property_id', $propertyId)->where('idempotency_key', $key)->first();

        if ($line === null) {
            return null;
        }

        $payment = Payment::query()->where('property_id', $propertyId)->where('folio_line_id', $line->id)->first();

        return $payment === null || $payment->folio_id !== $folioId
            ? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND)
            : PaymentResult::replayed($payment);
    }
}
