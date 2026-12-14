<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Data\CityLedger\AgingReportData;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use Carbon\CarbonImmutable;

/**
 * Builds the view data for city ledger PDFs: invoice, receipt, statement and aging. The invoice keeps the values
 * it was issued with; nothing is recomputed from the company's current details.
 */
final class CityLedgerDocumentBuilder
{
    public function __construct(
        private ArInvoiceDetail $detail,
        private StatementBuilder $statements,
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
     * @return array<string, mixed>
     */
    public function receipt(Property $property, ArPayment $payment): array
    {
        $company = $payment->company()->firstOrFail();
        $print = PrintSetting::forProperty($property);

        return [
            'title' => __('Receipt'),
            'receiptNumber' => $payment->receipt_number,
            'receivedOn' => $payment->received_on->format('j M Y'),
            'company' => $this->companyBillTo($company),
            'method' => (string) $payment->paymentMethod?->name,
            'reference' => $payment->reference,
            'amount' => (string) $payment->amount,
            'receivedBy' => $payment->receiver->name ?? __('System'),
            'notes' => $payment->notes,
            'propertyName' => $property->legal_name ?: $property->name,
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'footerText' => $print->footer_text,
            'style' => $this->style($print),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function statement(Property $property, Company $company, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $statement = $this->statements->build($company, $from, $to);
        $print = PrintSetting::forProperty($property);

        return [
            'title' => __('Statement of account'),
            'company' => $this->companyBillTo($company),
            'statement' => $statement,
            'propertyName' => $property->legal_name ?: $property->name,
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'style' => $this->style($print),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function aging(Property $property, AgingReportData $report): array
    {
        $print = PrintSetting::forProperty($property);

        return [
            'title' => __('Aging report'),
            'report' => $report,
            'propertyName' => $property->legal_name ?: $property->name,
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'style' => $this->style($print),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function companyBillTo(Company $company): array
    {
        return [
            'name' => $company->name,
            'brn' => $company->brn,
            'tin' => $company->tin,
            'sst' => $company->sst_registration_number,
            'lines' => array_values(array_filter([
                $company->billing_address_line1,
                $company->billing_address_line2,
                trim(($company->billing_postal_code ?? '').' '.($company->billing_city ?? '')),
                $company->billing_state_code,
            ], static fn (?string $line): bool => $line !== null && trim($line) !== '')),
            'country' => $company->billing_country_code,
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
