<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\EInvoice\EInvoiceType;
use App\Enums\Folio\FolioStatus;
use App\Exceptions\ActionRefused;
use App\Models\CityLedger\ArInvoice;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Folio\Folio;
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
 * Sends a closed folio's e-invoice to a company buyer. A folio has one live e-invoice: asking again returns it
 * and sends nothing. The record is saved under the settings lock, and only then is LHDN called.
 */
final class SubmitFolioEInvoice
{
    public function __construct(
        private readonly FolioReportLines $reportLines,
        private readonly EInvoiceDocumentBuilder $builder,
        private readonly DocumentEncoder $encoder,
        private readonly SupplierDetails $supplier,
        private readonly CompanyBuyer $companyBuyer,
        private readonly SendEInvoiceDocument $send,
    ) {}

    public function __invoke(User $actor, Property $property, Folio $folio): EInvoiceSubmission
    {
        [$record, $created] = DB::transaction(fn (): array => $this->reserve($actor, $property, $folio));

        return $created ? ($this->send)($this->settings($property), $record) : $record;
    }

    /** @return array{EInvoiceSubmission, bool} */
    private function reserve(User $actor, Property $property, Folio $folio): array
    {
        $settings = $this->settings($property, lock: true);
        if (! $settings->enabled) {
            throw ActionRefused::because(__('E-invoices are off for this property. Switch them on in E-invoice settings.'), 'einvoice_off');
        }

        $folio = Folio::query()->where('property_id', $property->id)->whereKey($folio->id)->firstOrFail();
        if ($folio->status !== FolioStatus::Closed) {
            throw ActionRefused::because(__('Close the folio before sending its e-invoice.'), 'folio_not_closed');
        }

        if (ArInvoice::query()->where('property_id', $property->id)->where('folio_id', $folio->id)
            ->where('type', ArInvoiceType::Invoice->value)->where('status', '<>', ArInvoiceStatus::Void->value)->exists()) {
            throw ActionRefused::because(__('This stay is billed to a company. Send it from its City ledger invoice.'), 'city_ledger_invoice');
        }

        $live = EInvoiceSubmission::query()->where('property_id', $property->id)->where('folio_id', $folio->id)
            ->where('scope', EInvoiceScope::Folio->value)->whereIn('status', $this->liveStatuses())->first();
        if ($live !== null) {
            return [$live, false];
        }

        if ($this->inOpenMonthlySummary($property, $folio)) {
            throw ActionRefused::because(__('This stay is in a monthly summary that is still open. Wait for that summary to be validated.'), 'in_monthly_summary');
        }

        $company = $folio->payerCompany;
        if ($company === null) {
            throw ActionRefused::because(__('This folio is not billed to a company. Only company buyers can be sent individually for now.'), 'no_company_buyer');
        }

        $missing = [...$this->supplier->missing($settings), ...$this->companyBuyer->missing($company)];
        if ($missing !== []) {
            throw ActionRefused::because(__('Complete these before sending: :fields.', ['fields' => implode(', ', $missing)]), 'details_missing');
        }

        $lines = $this->reportLines->for($folio);
        $total = array_reduce($lines, fn (BigDecimal $sum, $line): BigDecimal => $sum->plus($line->amount)->plus($line->tax()), BigDecimal::zero());
        if ($total->isLessThanOrEqualTo(0)) {
            throw ActionRefused::because(__('Nothing to report on this folio. Its charges were all reversed.'), 'nothing_to_report');
        }

        if (blank($folio->invoice_number)) {
            throw ActionRefused::because(__('Close the folio to give it an invoice number first.'), 'no_invoice_number');
        }

        $attempt = EInvoiceSubmission::query()->where('folio_id', $folio->id)->count() + 1;
        $number = $attempt === 1 ? (string) $folio->invoice_number : $folio->invoice_number.'-'.$attempt;

        $built = $this->builder->build($number, EInvoiceType::Invoice, now(), $this->supplier->from($settings), $this->companyBuyer->from($company), $lines);
        $encoded = $this->encoder->encode($built['payload'], $number);

        $record = EInvoiceSubmission::query()->create([
            'property_id' => $property->id,
            'scope' => EInvoiceScope::Folio,
            'type' => EInvoiceType::Invoice,
            'status' => EInvoiceStatus::Pending,
            'submission_key' => 'folio:'.$folio->id.':'.$attempt,
            'document_number' => $number,
            'folio_id' => $folio->id,
            'company_id' => $company->id,
            'created_by' => $actor->id,
            'document_hash' => $encoded['documentHash'],
            'total_amount' => (string) $built['total'],
            'tax_amount' => (string) $built['tax'],
            'currency' => 'MYR',
            'document_snapshot' => $built['payload'],
            'buyer_snapshot' => $this->companyBuyer->from($company),
            'sent_at' => now(),
        ]);

        return [$record, true];
    }

    private function settings(Property $property, bool $lock = false): PropertyEInvoiceSetting
    {
        $query = PropertyEInvoiceSetting::query()->where('property_id', $property->id);

        return ($lock ? $query->lockForUpdate() : $query)->first()
            ?? throw ActionRefused::because(__('Save the E-invoice settings first.'), 'einvoice_not_set_up');
    }

    private function inOpenMonthlySummary(Property $property, Folio $folio): bool
    {
        return DB::table('e_invoice_submission_folios as link')
            ->join('e_invoice_submissions as summary', 'summary.id', '=', 'link.e_invoice_submission_id')
            ->where('link.property_id', $property->id)->where('link.folio_id', $folio->id)
            ->where('summary.scope', EInvoiceScope::Monthly->value)
            ->whereIn('summary.status', array_map(fn (EInvoiceStatus $status): string => $status->value, $this->liveStatuses()))
            ->exists();
    }

    /** @return list<EInvoiceStatus> */
    private function liveStatuses(): array
    {
        return array_values(array_filter(EInvoiceStatus::cases(), fn (EInvoiceStatus $status): bool => $status->isLive()));
    }
}
