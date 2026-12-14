<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArPaymentBalance;
use App\Services\CityLedger\ArPaymentResult;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Fills the company's open invoices oldest first (by due date, then id) with what the payment has left. What is
 * left after the last invoice stays as credit. It runs AllocateArPayment, so the same locks and checks apply.
 */
final class AutoAllocateArPayment
{
    public function __construct(
        private AllocateArPayment $allocate,
        private ArInvoiceBalance $invoiceBalance,
        private ArPaymentBalance $paymentBalance,
    ) {}

    public function __invoke(User $actor, ArPayment $payment): ArPaymentResult
    {
        return DB::transaction(function () use ($actor, $payment): ArPaymentResult {
            $locked = ArPayment::query()->where('property_id', $payment->property_id)->lockForUpdate()->findOrFail($payment->id);

            if ($locked->voided_at !== null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_PAYMENT_NOT_ALLOCATABLE);
            }

            $remaining = BigDecimal::of($this->paymentBalance->unallocated($locked));
            $amounts = [];

            $invoices = ArInvoice::query()
                ->where('property_id', $locked->property_id)
                ->where('company_id', $locked->company_id)
                ->where('type', ArInvoiceType::Invoice->value)
                ->where('status', ArInvoiceStatus::Open->value)
                ->orderBy('due_on')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($invoices as $invoice) {
                if ($remaining->isNegativeOrZero()) {
                    break;
                }

                $balance = $this->invoiceBalance->forInvoice($invoice);

                if (BigDecimal::of($balance)->isNegativeOrZero()) {
                    continue;
                }

                $amount = BigDecimal::min($balance, $remaining);
                $amounts[$invoice->id] = (string) $amount->toScale(2);
                $remaining = $remaining->minus($amount);
            }

            return $amounts === []
                ? ArPaymentResult::done($locked)
                : ($this->allocate)($actor, $locked, $amounts);
        });
    }
}
