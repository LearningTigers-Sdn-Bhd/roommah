<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArPaymentBalance;
use App\Services\CityLedger\ArPaymentResult;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Matches part of a payment to invoices of its company, by invoice id and amount. All lines or none. The payment
 * row is locked first, then the invoices in id order, and every check runs before the first write. An invoice that
 * reaches a balance of 0 becomes Settled.
 */
final class AllocateArPayment
{
    public function __construct(
        private ArInvoiceBalance $invoiceBalance,
        private ArPaymentBalance $paymentBalance,
    ) {}

    /**
     * @param  array<int, string>  $amounts  Amount by invoice id.
     */
    public function __invoke(User $actor, ArPayment $payment, array $amounts): ArPaymentResult
    {
        return DB::transaction(function () use ($actor, $payment, $amounts): ArPaymentResult {
            $locked = ArPayment::query()->where('property_id', $payment->property_id)->lockForUpdate()->findOrFail($payment->id);

            if ($locked->voided_at !== null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_PAYMENT_NOT_ALLOCATABLE);
            }

            if ($amounts === []) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_AMOUNT_INVALID);
            }

            ksort($amounts);
            $invoices = ArInvoice::query()
                ->where('property_id', $locked->property_id)
                ->whereIn('id', array_keys($amounts))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $total = BigDecimal::zero();

            foreach ($amounts as $invoiceId => $amount) {
                $invoice = $invoices->get((int) $invoiceId);

                if (! $invoice instanceof ArInvoice
                    || $invoice->company_id !== $locked->company_id
                    || $invoice->type !== ArInvoiceType::Invoice
                    || $invoice->status === ArInvoiceStatus::Void) {
                    return ArPaymentResult::refused(ArPaymentResult::REFUSAL_INVOICE_NOT_ALLOCATABLE);
                }

                $amount = (string) $amount;

                if (preg_match('/^\d+(\.\d{1,2})?$/', $amount) !== 1 || BigDecimal::of($amount)->isNegativeOrZero()) {
                    return ArPaymentResult::refused(ArPaymentResult::REFUSAL_AMOUNT_INVALID);
                }

                if (BigDecimal::of($amount)->isGreaterThan($this->invoiceBalance->forInvoice($invoice))) {
                    return ArPaymentResult::refused(ArPaymentResult::REFUSAL_EXCEEDS_INVOICE_BALANCE);
                }

                $total = $total->plus($amount);
            }

            if ($total->isGreaterThan($this->paymentBalance->unallocated($locked))) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_EXCEEDS_UNALLOCATED);
            }

            $allocations = [];

            foreach ($amounts as $invoiceId => $amount) {
                $allocation = new ArAllocation([
                    'ar_payment_id' => $locked->id,
                    'ar_invoice_id' => (int) $invoiceId,
                    'amount' => (string) BigDecimal::of((string) $amount)->toScale(2),
                    'created_by' => $actor->id,
                ]);
                $allocation->save();
                $allocations[] = $allocation;

                $this->syncInvoiceStatus($invoices->get((int) $invoiceId));
            }

            activity()
                ->performedOn($locked->company()->firstOrFail())
                ->causedBy($actor)
                ->event('ar_payment.allocated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'ar_payment_id' => $locked->id,
                    'receipt_number' => $locked->receipt_number,
                    'allocations' => array_map(static fn (ArAllocation $one): array => [
                        'ar_invoice_id' => $one->ar_invoice_id,
                        'amount' => (string) $one->amount,
                    ], $allocations),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('City ledger payment allocated');

            return ArPaymentResult::done($locked, $allocations);
        });
    }

    public function syncInvoiceStatus(?ArInvoice $invoice): void
    {
        if (! $invoice instanceof ArInvoice || $invoice->status === ArInvoiceStatus::Void) {
            return;
        }

        $balance = BigDecimal::of($this->invoiceBalance->forInvoice($invoice));
        $status = $balance->isZero() ? ArInvoiceStatus::Settled : ArInvoiceStatus::Open;

        if ($invoice->status !== $status) {
            $invoice->status = $status;
            $invoice->save();
        }
    }
}
