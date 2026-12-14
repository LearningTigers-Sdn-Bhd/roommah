<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;

/**
 * Builds the view data for the city ledger invoice PDF. The invoice keeps the values
 * it was issued with; nothing is recomputed from the company's current details.
 */
final class CityLedgerDocumentBuilder
{
    public function __construct(
        private ArInvoiceDetail $detail,
        private PropertyBusinessDate $businessDate,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function invoice(Property $property, ArInvoice $invoice): array
    {
        $data = $this->detail->build($invoice, $this->businessDate->date($property));
        $print = PrintSetting::forProperty($property);
        $issued = $invoice->document;

        return [
            'title' => $invoice->type === ArInvoiceType::CreditNote ? __('Credit note') : __('Invoice'),
            'number' => $invoice->number,
            'status' => $invoice->status->value,
            'issuedOn' => $invoice->issued_on->format('j M Y'),
            'dueOn' => $invoice->due_on?->format('j M Y'),
            'propertyName' => $issued['property_name'] ?? '',
            'propertyAddress' => $issued['property_address'] ?? '',
            'company' => $issued['company'] ?? ['name' => '', 'brn' => null, 'tin' => null, 'sst' => null, 'lines' => [], 'country' => null],
            'reason' => $invoice->reason,
            'lines' => $data->lines,
            'paid' => $issued['paid'] ?? [],
            'amount' => $data->amount,
            'credited' => $data->credited,
            'balance' => $data->balance,
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'style' => $this->style($print),
        ];
    }

    /**
     * @return array{fontFamily: string, fontSize: string, tableStyle: string}
     */
    private function style(PrintSetting $print): array
    {
        return [
            'fontFamily' => $print->font->cssFamily(),
            'fontSize' => $print->font_size->cssSize(),
            'tableStyle' => $print->table_style->value,
        ];
    }
}
