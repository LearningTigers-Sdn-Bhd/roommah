<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Data\CityLedger\ArInvoiceDetailData;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use Carbon\CarbonImmutable;

/**
 * The invoice page: header, frozen figures, the folio lines it was made from, its credit notes and allocations.
 * Everything is read; a correction is a new document.
 */
final class ArInvoiceDetail
{
    public function __construct(
        private ArInvoiceBalance $invoiceBalance,
        private ArInvoiceVoidCheck $voidCheck,
    ) {}

    public function build(ArInvoice $invoice, CarbonImmutable $businessDate): ArInvoiceDetailData
    {
        $invoice->loadMissing(['company:id,name', 'folio:id,number,invoice_number', 'creditNotes', 'allocations.payment']);

        $credited = (string) $invoice->creditNotes()
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->selectRaw('COALESCE(SUM(amount), 0)::numeric(14, 2) AS total')
            ->value('total');

        $balance = $invoice->credit_for_invoice_id !== null ? '0.00' : $this->invoiceBalance->forInvoice($invoice);
        $isInvoice = $invoice->type === ArInvoiceType::Invoice;
        $overdue = $isInvoice
            && $invoice->status === ArInvoiceStatus::Open
            && $invoice->due_on !== null
            && $invoice->due_on->lt($businessDate);

        return new ArInvoiceDetailData(
            id: $invoice->id,
            number: $invoice->number,
            type: $invoice->type->value,
            typeLabel: $invoice->type->label(),
            companyId: $invoice->company_id,
            companyName: (string) $invoice->company?->name,
            folioId: $invoice->folio_id,
            folioNumber: $invoice->folio?->number,
            invoiceNumber: $invoice->folio?->invoice_number,
            issuedOn: $invoice->issued_on->toDateString(),
            dueOn: $invoice->due_on?->toDateString(),
            amount: (string) $invoice->amount,
            credited: $credited,
            balance: $balance,
            reason: $invoice->reason,
            status: $invoice->status->value,
            statusLabel: $invoice->status->label(),
            overdue: $overdue,
            lines: $invoice->document['lines'] ?? [],
            creditNotes: $this->creditNotes($invoice),
            allocations: $this->allocations($invoice),
            blockedBy: array_filter([$this->voidCheck->blockedBy($invoice)]),
            canCreditNote: $isInvoice && $invoice->status !== ArInvoiceStatus::Void,
            canVoid: $invoice->status !== ArInvoiceStatus::Void,
        );
    }

    /**
     * @return list<array{number: string, issuedOn: string, amount: string, reason: string|null, status: string}>
     */
    private function creditNotes(ArInvoice $invoice): array
    {
        return array_values($invoice->creditNotes()
            ->orderBy('id')
            ->get()
            ->map(static fn (ArInvoice $note): array => [
                'number' => $note->number,
                'issuedOn' => $note->issued_on->toDateString(),
                'amount' => (string) $note->amount,
                'reason' => $note->reason,
                'status' => $note->status->value,
            ])
            ->all());
    }

    /**
     * @return list<array{receipt: string, receivedOn: string, amount: string, id: int}>
     */
    private function allocations(ArInvoice $invoice): array
    {
        return array_values($invoice->allocations()
            ->active()
            ->with('payment:id,receipt_number,received_on')
            ->orderBy('id')
            ->get()
            ->map(static fn ($allocation): array => [
                'receipt' => (string) $allocation->payment?->receipt_number,
                'receivedOn' => (string) $allocation->payment?->received_on?->toDateString(),
                'amount' => (string) $allocation->amount,
                'id' => $allocation->id,
            ])
            ->all());
    }
}
