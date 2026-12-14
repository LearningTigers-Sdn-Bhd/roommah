<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;

/**
 * What an AR invoice still owes: its amount plus its non-void credit notes (negative) minus its active
 * allocations. Nothing is stored. Credit notes and void documents have no outstanding balance.
 */
final class ArInvoiceBalance
{
    public function forInvoice(ArInvoice $invoice): string
    {
        if ($invoice->credit_for_invoice_id !== null || $invoice->status === ArInvoiceStatus::Void) {
            return '0.00';
        }

        $credited = (string) ArInvoice::query()
            ->where('property_id', $invoice->property_id)
            ->where('credit_for_invoice_id', $invoice->id)
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->selectRaw('COALESCE(SUM(amount), 0)::numeric(14, 2) AS credits')
            ->value('credits');

        $allocated = (string) ArAllocation::query()
            ->where('property_id', $invoice->property_id)
            ->where('ar_invoice_id', $invoice->id)
            ->active()
            ->selectRaw('COALESCE(SUM(amount), 0)::numeric(14, 2) AS allocated')
            ->value('allocated');

        return $this->fromFigures((string) $invoice->amount, $credited, $allocated);
    }

    /**
     * The balances of a page of invoices, in two queries.
     *
     * @param  Collection<int, ArInvoice>  $invoices
     * @return array<int, string> Balance by invoice id.
     */
    public function forInvoices(Collection $invoices): array
    {
        $ids = $invoices->modelKeys();
        $propertyId = $invoices->first()?->property_id;
        $credits = ArInvoice::query()
            ->where('property_id', $propertyId)
            ->whereIn('credit_for_invoice_id', $ids)
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->groupBy('credit_for_invoice_id')
            ->selectRaw('credit_for_invoice_id, SUM(amount)::numeric(14, 2) AS total')
            ->pluck('total', 'credit_for_invoice_id');
        $allocations = ArAllocation::query()
            ->where('property_id', $propertyId)
            ->whereIn('ar_invoice_id', $ids)
            ->active()
            ->groupBy('ar_invoice_id')
            ->selectRaw('ar_invoice_id, SUM(amount)::numeric(14, 2) AS total')
            ->pluck('total', 'ar_invoice_id');
        $balances = [];

        foreach ($invoices as $invoice) {
            $balances[$invoice->id] = $invoice->credit_for_invoice_id !== null || $invoice->status === ArInvoiceStatus::Void ? '0.00' : $this->fromFigures(
                (string) $invoice->amount,
                (string) ($credits[$invoice->id] ?? '0'),
                (string) ($allocations[$invoice->id] ?? '0'),
            );
        }

        return $balances;
    }

    public function fromFigures(string $amount, string $credited, string $allocated): string
    {
        return (string) BigDecimal::of($amount)->plus($credited)->minus($allocated)->toScale(2);
    }

    /**
     * The receipt numbers of the invoice's active allocations, oldest first.
     *
     * @return list<string>
     */
    public function activeReceiptNumbers(ArInvoice $invoice): array
    {
        return array_values(ArAllocation::query()
            ->where('property_id', $invoice->property_id)
            ->where('ar_invoice_id', $invoice->id)
            ->active()
            ->with('payment:id,receipt_number,reference')
            ->orderBy('id')
            ->get()
            ->map(static fn (ArAllocation $allocation): string => (string) $allocation->payment?->receipt_number)
            ->filter()
            ->values()
            ->all());
    }

    /**
     * The active allocations of the invoice, oldest first, with their receipt numbers.
     *
     * @return list<ArAllocation>
     */
    public function activeAllocations(ArInvoice $invoice): array
    {
        return array_values(ArAllocation::query()
            ->where('property_id', $invoice->property_id)
            ->where('ar_invoice_id', $invoice->id)
            ->active()
            ->with('payment:id,receipt_number,received_on')
            ->orderBy('id')
            ->get()
            ->all());
    }
}
