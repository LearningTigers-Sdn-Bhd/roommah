<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Data\CityLedger\ArPaymentRowData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\Catalogues\PaymentMethod;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The payments tab of a company and the open invoices an allocation dialog offers, in a fixed number of queries.
 */
final class ArPaymentDirectory
{
    public function __construct(
        private ArPaymentBalance $paymentBalance,
        private ArInvoiceBalance $invoiceBalance,
    ) {}

    /**
     * @return list<ArPaymentRowData>
     */
    public function payments(Company $company): array
    {
        $payments = ArPayment::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->with(['paymentMethod:id,name', 'allocations' => fn ($query) => $query
                ->where('property_id', $company->property_id)->active()->with('invoice:id,number')->orderBy('id')])
            ->orderByDesc('received_on')
            ->orderByDesc('id')
            ->get();

        $unallocated = $this->paymentBalance->unallocatedFor($company->property_id, array_values($payments->pluck('id')->map(intval(...))->all()));

        return array_values($payments->map(static fn (ArPayment $payment): ArPaymentRowData => (new ArPaymentRowData(
            id: $payment->id,
            receiptNumber: $payment->receipt_number,
            receivedOn: $payment->received_on->toDateString(),
            method: (string) $payment->paymentMethod?->name,
            reference: $payment->reference,
            amount: (string) $payment->amount,
            unallocated: $unallocated[$payment->id] ?? '0.00',
            voided: $payment->voided_at !== null,
            statusLabel: $payment->voided_at === null ? __('Recorded') : __('Voided'),
            allocations: array_values($payment->allocations->map(static fn ($allocation): array => [
                'id' => $allocation->id, 'invoiceId' => $allocation->ar_invoice_id,
                'number' => (string) $allocation->invoice?->number, 'amount' => (string) $allocation->amount,
            ])->all()),
        )))->all());
    }

    /**
     * The company's open invoices with their balance, oldest due first.
     *
     * @return list<array{id: int, number: string, dueOn: string|null, balance: string}>
     */
    public function openInvoices(Company $company): array
    {
        $invoices = ArInvoice::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->where('type', ArInvoiceType::Invoice->value)
            ->where('status', ArInvoiceStatus::Open->value)
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        $rows = [];
        $balances = $this->invoiceBalance->forInvoices($invoices);

        foreach ($invoices as $invoice) {
            $balance = $balances[$invoice->id];

            if (! BigDecimal::of($balance)->isPositive()) {
                continue;
            }

            $rows[] = [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'dueOn' => $invoice->due_on?->toDateString(),
                'balance' => $balance,
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function slips(Company $company): array
    {
        return array_values($company->paymentProofs()
            ->where('property_id', $company->property_id)
            ->with(['uploader:id,name', 'bankAccount:id,bank_name', 'invoice:id,number'])
            ->latest('id')
            ->get()
            ->map(static fn ($proof): array => [
                'id' => $proof->id,
                'amount' => (string) $proof->amount,
                'reference' => $proof->reference,
                'status' => $proof->status->value,
                'status_label' => $proof->status->label(),
                'sent_on' => $proof->created_at?->toDateString(),
                'sent_by' => $proof->uploader?->name,
                'invoice_number' => $proof->invoice?->number,
                'invoice_id' => $proof->ar_invoice_id,
                'reservation_id' => $proof->reservation_id,
                'bank' => $proof->bankAccount?->bank_name,
                'reject_reason' => $proof->reject_reason,
            ])->all());
    }

    /**
     * The active methods an AR payment may use: no OTA collected, no city ledger, no online.
     *
     * @return Collection<int, PaymentMethod>
     */
    public function methods(Company $company): Collection
    {
        return PaymentMethod::query()
            ->where('property_id', $company->property_id)
            ->active()
            ->whereNotIn('type', [PaymentMethodType::OtaCollected->value, PaymentMethodType::DirectBill->value, PaymentMethodType::Online->value])
            ->ordered()
            ->get();
    }
}
