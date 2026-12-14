<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\EInvoice\EInvoiceType;
use App\Exceptions\ActionRefused;
use App\Models\CityLedger\ArInvoice;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\EInvoice\CompanyBuyer;
use App\Services\EInvoice\DocumentEncoder;
use App\Services\EInvoice\EInvoiceDocumentBuilder;
use App\Services\EInvoice\FolioReportLines;
use App\Services\EInvoice\SupplierDetails;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Sends a company's City ledger invoice. It carries the stay's own lines under the invoice number, so LHDN gets
 * the stay once. Only a live invoice qualifies: a credit note, a void one or one with no stay is refused.
 */
final class SubmitCityLedgerEInvoice
{
    public function __construct(
        private readonly FolioReportLines $reportLines,
        private readonly EInvoiceDocumentBuilder $builder,
        private readonly DocumentEncoder $encoder,
        private readonly SupplierDetails $supplier,
        private readonly CompanyBuyer $companyBuyer,
        private readonly SendEInvoiceDocument $send,
    ) {}

    public function __invoke(User $actor, Property $property, ArInvoice $invoice): EInvoiceSubmission
    {
        [$settings, $record, $created] = DB::transaction(fn (): array => $this->reserve($actor, $property, $invoice));

        return $created ? ($this->send)($settings, $record) : $record;
    }

    /** @return array{PropertyEInvoiceSetting, EInvoiceSubmission, bool} */
    private function reserve(User $actor, Property $property, ArInvoice $invoice): array
    {
        $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->lockForUpdate()->first();
        if ($settings === null || ! $settings->enabled) {
            throw ActionRefused::because(__('E-invoices are off for this property. Switch them on in E-invoice settings.'), 'einvoice_off');
        }

        $invoice = ArInvoice::query()->where('property_id', $property->id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
        if ($invoice->type !== ArInvoiceType::Invoice || $invoice->status === ArInvoiceStatus::Void) {
            throw ActionRefused::because(__('Only a live City ledger invoice can be sent as an e-invoice.'), 'not_live_invoice');
        }

        $live = EInvoiceSubmission::query()->where('property_id', $property->id)->where('ar_invoice_id', $invoice->id)
            ->where('scope', EInvoiceScope::CityLedger->value)->whereIn('status', [EInvoiceStatus::Pending->value, EInvoiceStatus::Submitted->value, EInvoiceStatus::Valid->value])
            ->first();
        if ($live !== null) {
            return [$settings, $live, false];
        }

        $company = $invoice->company;
        $folio = $invoice->folio;
        if ($company === null || $folio === null) {
            throw ActionRefused::because(__('This invoice has no company or stay to report.'), 'nothing_to_report');
        }

        $missing = [...$this->supplier->missing($settings), ...$this->companyBuyer->missing($company)];
        if ($missing !== []) {
            throw ActionRefused::because(__('Complete these before sending: :fields.', ['fields' => implode(', ', $missing)]), 'details_missing');
        }

        $lines = $this->reportLines->for($folio);
        $total = array_reduce($lines, fn (BigDecimal $sum, $line): BigDecimal => $sum->plus($line->amount)->plus($line->tax()), BigDecimal::zero());
        if ($total->isLessThanOrEqualTo(0)) {
            throw ActionRefused::because(__('Nothing to report on this invoice. Its charges were all reversed.'), 'nothing_to_report');
        }

        $attempt = EInvoiceSubmission::query()->where('ar_invoice_id', $invoice->id)->count() + 1;
        $number = $attempt === 1 ? (string) $invoice->number : $invoice->number.'-'.$attempt;

        $built = $this->builder->build($number, EInvoiceType::Invoice, now(), $this->supplier->from($settings), $this->companyBuyer->from($company), $lines);
        $record = EInvoiceSubmission::query()->create([
            'property_id' => $property->id,
            'scope' => EInvoiceScope::CityLedger,
            'type' => EInvoiceType::Invoice,
            'status' => EInvoiceStatus::Pending,
            'submission_key' => 'city_ledger:'.$invoice->id.':'.$attempt,
            'document_number' => $number,
            'ar_invoice_id' => $invoice->id,
            'company_id' => $company->id,
            'created_by' => $actor->id,
            'document_hash' => $this->encoder->encode($built['payload'], $number)['documentHash'],
            'total_amount' => (string) $built['total'],
            'tax_amount' => (string) $built['tax'],
            'currency' => 'MYR',
            'document_snapshot' => $built['payload'],
            'buyer_snapshot' => $this->companyBuyer->from($company),
            'sent_at' => now(),
        ]);

        return [$settings, $record, true];
    }
}
