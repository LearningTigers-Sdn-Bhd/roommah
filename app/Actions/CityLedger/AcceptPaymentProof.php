<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Actions\Payments\RecordPayment;
use App\Data\CityLedger\NewArPaymentData;
use App\Data\Payments\NewPaymentData;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\CityLedger\PaymentProofStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Models\Catalogues\PaymentMethod;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\CityLedger\PaymentProof;
use App\Models\Folio\Folio;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArPaymentBalance;
use App\Services\CityLedger\PaymentProofResult;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Accepts a company payment slip and records the money once: an AR payment when the slip names an invoice or the
 * account, or a payment on the booking's open company-paid folio. A slip already reviewed is refused, so two
 * reviewers cannot post twice. A slip is never money by itself.
 */
final class AcceptPaymentProof
{
    public function __construct(
        private RecordArPayment $recordArPayment,
        private AutoAllocateArPayment $autoAllocate,
        private AllocateArPayment $allocate,
        private RecordPayment $recordPayment,
        private ArPaymentBalance $paymentBalance,
        private ArInvoiceBalance $invoiceBalance,
    ) {}

    public function __invoke(User $actor, PaymentProof $proof, ?int $paymentMethodId = null): PaymentProofResult
    {
        return DB::transaction(function () use ($actor, $proof, $paymentMethodId): PaymentProofResult {
            $locked = PaymentProof::query()->where('property_id', $proof->property_id)->lockForUpdate()->findOrFail($proof->id);

            if ($locked->status !== PaymentProofStatus::Submitted) {
                return PaymentProofResult::refused(PaymentProofResult::REFUSAL_ALREADY_REVIEWED);
            }

            $reservation = $locked->reservation_id === null
                ? null
                : Reservation::query()->where('property_id', $locked->property_id)->find($locked->reservation_id);
            $invoice = $locked->ar_invoice_id === null
                ? null
                : ArInvoice::query()->where('property_id', $locked->property_id)->find($locked->ar_invoice_id);
            $folio = $reservation instanceof Reservation ? $this->openCompanyFolio($locked, $reservation) : null;

            return $folio instanceof Folio && $invoice === null
                ? $this->acceptOnFolio($actor, $locked, $reservation, $folio, $paymentMethodId)
                : $this->acceptOnAccount($actor, $locked, $invoice, $paymentMethodId);
        });
    }

    private function acceptOnAccount(User $actor, PaymentProof $proof, ?ArInvoice $invoice, ?int $paymentMethodId): PaymentProofResult
    {
        $company = $proof->company ?? $invoice?->company;
        $method = $this->method($proof->property_id, $paymentMethodId);

        if ($company === null) {
            return PaymentProofResult::refused(PaymentProofResult::REFUSAL_NO_TARGET);
        }

        if (! $method instanceof PaymentMethod) {
            return PaymentProofResult::refused(PaymentProofResult::REFUSAL_NO_METHOD);
        }

        $recorded = ($this->recordArPayment)($actor, $company, new NewArPaymentData(
            paymentMethodId: $method->id,
            amount: (string) $proof->amount,
            receivedOn: null,
            reference: $proof->reference,
            notes: null,
            idempotencyKey: 'slip:'.$proof->id,
        ));

        if ($recorded->isRefused() || ! $recorded->payment instanceof ArPayment) {
            return PaymentProofResult::refused(PaymentProofResult::REFUSAL_PAYMENT_FAILED);
        }

        $this->allocateSlip($actor, $recorded->payment, $invoice);

        $proof->forceFill([
            'status' => PaymentProofStatus::Accepted,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'ar_payment_id' => $recorded->payment->id,
        ])->save();

        $this->log($actor, $proof);

        return PaymentProofResult::acceptedOnAccount($recorded->payment);
    }

    private function acceptOnFolio(
        User $actor,
        PaymentProof $proof,
        Reservation $reservation,
        Folio $folio,
        ?int $paymentMethodId,
    ): PaymentProofResult {
        $method = $this->method($proof->property_id, $paymentMethodId);

        if (! $method instanceof PaymentMethod) {
            return PaymentProofResult::refused(PaymentProofResult::REFUSAL_NO_METHOD);
        }

        $recorded = ($this->recordPayment)(
            $actor,
            $reservation,
            $folio,
            null,
            new NewPaymentData(
                paymentMethodId: $method->id,
                purpose: PaymentPurpose::Settlement,
                amount: (string) $proof->amount,
                reference: $proof->reference,
                idempotencyKey: 'proof:'.$proof->id,
            ),
        );

        if ($recorded->isRefused() || $recorded->payment === null) {
            return PaymentProofResult::refused(PaymentProofResult::REFUSAL_PAYMENT_FAILED);
        }

        $proof->forceFill([
            'status' => PaymentProofStatus::Accepted,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'payment_id' => $recorded->payment->id,
        ])->save();

        $this->log($actor, $proof);

        return PaymentProofResult::acceptedOnFolio($recorded->payment);
    }

    /**
     * The slip's invoice first while it is open, then the oldest open invoices; what is left stays as credit.
     */
    private function allocateSlip(User $actor, ArPayment $payment, ?ArInvoice $invoice): void
    {
        $remaining = $this->paymentBalance->unallocated($payment);
        $invoice = $invoice === null ? null : ArInvoice::query()
            ->where('property_id', $payment->property_id)
            ->where('company_id', $payment->company_id)
            ->lockForUpdate()->find($invoice->id);

        if ($invoice instanceof ArInvoice
            && $invoice->status === ArInvoiceStatus::Open
            && $invoice->type === ArInvoiceType::Invoice
            && BigDecimal::of($remaining)->isPositive()) {
            $amount = BigDecimal::min($remaining, $this->invoiceBalance->forInvoice($invoice))->toScale(2);

            if ($amount->isPositive()) {
                ($this->allocate)($actor, $payment, [$invoice->id => (string) $amount]);
            }
        }

        if (BigDecimal::of($this->paymentBalance->unallocated($payment))->isPositive()) {
            ($this->autoAllocate)($actor, $payment);
        }
    }

    private function openCompanyFolio(PaymentProof $proof, Reservation $reservation): ?Folio
    {
        if ($proof->company_id === null) {
            return null;
        }

        return Folio::query()
            ->where('property_id', $proof->property_id)
            ->where('reservation_id', $reservation->id)
            ->whereIn('type', [FolioType::Master->value, FolioType::ThirdParty->value])
            ->where('status', FolioStatus::Open->value)
            ->where('payer_company_id', $proof->company_id)
            ->oldest('id')
            ->first();
    }

    private function method(int $propertyId, ?int $paymentMethodId): ?PaymentMethod
    {
        return PaymentMethod::query()
            ->where('property_id', $propertyId)
            ->active()
            // A slip is evidence of a bank transfer, so no other method may record it.
            ->where('type', 'bank_transfer')
            ->when($paymentMethodId !== null, static fn ($query) => $query->whereKey($paymentMethodId))
            ->ordered()
            ->first();
    }

    private function log(User $actor, PaymentProof $proof): void
    {
        activity()
            ->performedOn($proof)
            ->causedBy($actor)
            ->event('payment_proof.accepted')
            ->withProperties([
                'property_id' => $proof->property_id,
                'payment_proof_id' => $proof->id,
                'amount' => (string) $proof->amount,
                'ar_payment_id' => $proof->ar_payment_id,
                'payment_id' => $proof->payment_id,
            ])
            ->tap(static function (Activity $activity) use ($proof): void {
                $activity->property_id = $proof->property_id;
            })
            ->log('Payment proof accepted');
    }
}
