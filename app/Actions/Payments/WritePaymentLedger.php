<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Folio\PostFolioCharge;
use App\Data\Payments\NewPaymentData;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Payments\PaymentStatus;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Folio\Contracts\BillableReservation;
use App\Services\Payments\PaymentQuoteResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Writes the surcharge lines, payment ledger line, receipt number, payment row, and activity log atomically.
 */
final class WritePaymentLedger
{
    public function __construct(
        private PostFolioCharge $postFolioCharge,
        private NextDocumentNumber $nextDocumentNumber,
    ) {}

    public function __invoke(
        ?User $actor,
        BillableReservation $reservation,
        Property $property,
        Folio $target,
        PaymentMethod $method,
        PaymentQuoteResult $quote,
        NewPaymentData $data,
        string $key,
        ?string $reference,
        string $postingDate,
        string $serviceDate,
        string $receivedOn,
    ): PaymentResult {
        $postingGroup = (string) Str::uuid();
        $notes = filled($data->notes) ? trim((string) $data->notes) : null;
        $receiptNumber = ($this->nextDocumentNumber)($property, DocumentType::Receipt)->reference;
        $surchargeLines = [];

        if ($quote->tax !== null && $quote->surcharge !== null && $quote->surcharge->isPositive()) {
            $item = $method->surchargeChargeItem;

            if ($item === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
            }

            $surchargeLines = ($this->postFolioCharge)(
                actor: $actor,
                folio: $target,
                code: $item->transactionCode,
                description: $item->name,
                quantity: 1,
                unitAmount: $quote->surcharge,
                tax: $quote->tax,
                key: $key.':surcharge',
                postingDate: $postingDate,
                serviceDate: $serviceDate,
                postingGroup: $postingGroup,
            );
        }

        $total = (string) $quote->total?->getAmount();
        $line = new FolioLine([
            'transaction_code_id' => $method->transaction_code_id,
            'kind' => TransactionKind::Payment,
            'description' => $method->name,
            'notes' => $notes,
            'quantity' => 1,
            'unit_amount' => '-'.$total,
            'amount' => '-'.$total,
        ]);
        $line->property_id = $property->id;
        $line->folio_id = $target->id;
        $line->posting_group = $postingGroup;
        $line->posting_date = CarbonImmutable::parse($postingDate);
        $line->service_date = CarbonImmutable::parse($serviceDate);
        $line->idempotency_key = $key;
        $line->manual_batch_id = $data->manualBatchId;
        $line->user_id = $actor?->id;
        $line->save();

        $payment = new Payment([
            'folio_id' => $target->id,
            'payment_method_id' => $method->id,
            'amount' => $total,
            'purpose' => $data->purpose,
            'status' => PaymentStatus::Completed,
            'reference' => $reference,
            'received_on' => CarbonImmutable::parse($receivedOn),
            'notes' => $notes,
            'receipt_number' => $receiptNumber,
            'folio_line_id' => $line->id,
            'surcharge_line_id' => $surchargeLines[0]->id ?? null,
            'received_by' => $actor?->id,
            'received_at' => now(),
        ]);
        $payment->property_id = $property->id;
        $payment->save();

        $propertyId = $property->id;

        activity()
            ->performedOn($reservation->asModel())
            ->causedBy($actor)
            ->event('payment.recorded')
            ->withProperties([
                'property_id' => $propertyId,
                'folio_id' => $target->id,
                'payment_id' => $payment->id,
                'posting_group' => $postingGroup,
                'payment_method_id' => $method->id,
                'purpose' => $data->purpose->value,
                'amount' => (string) $quote->amount?->getAmount(),
                'surcharge' => (string) $quote->surcharge?->getAmount(),
                'total' => $total,
                'receipt_number' => $receiptNumber,
                'posting_date' => $postingDate,
                'service_date' => $serviceDate,
                'received_on' => $receivedOn,
            ])
            ->tap(static function (Activity $activity) use ($propertyId): void {
                $activity->property_id = $propertyId;
            })
            ->log('Payment recorded');

        return PaymentResult::recorded($payment->refresh(), [...$surchargeLines, $line->refresh()]);
    }
}
