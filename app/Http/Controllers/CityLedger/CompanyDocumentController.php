<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\StatementRangeRequest;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\CityLedger\AgingReport;
use App\Services\CityLedger\CityLedgerDocumentBuilder;
use App\Support\SafePdfFactory;
use Illuminate\Http\Response;

/**
 * Renders city ledger PDFs on demand: invoice, receipt, statement and aging. Nothing is stored.
 */
final class CompanyDocumentController extends Controller
{
    public function invoice(Property $property, ArInvoice $invoice, CityLedgerDocumentBuilder $builder, SafePdfFactory $pdfFactory): Response
    {
        $data = $builder->invoice($property, $invoice);
        $filename = 'invoice-'.$this->safeName((string) $invoice->number).'.pdf';

        return $pdfFactory->fromView('pdf.city-ledger-invoice', $data)->stream($filename);
    }

    public function receipt(Property $property, Company $company, ArPayment $payment, CityLedgerDocumentBuilder $builder, SafePdfFactory $pdfFactory): Response
    {
        $data = $builder->receipt($property, $payment);
        $filename = 'receipt-'.$this->safeName((string) $payment->receipt_number).'.pdf';

        return $pdfFactory->fromView('pdf.city-ledger-receipt', $data)->stream($filename);
    }

    public function statement(
        StatementRangeRequest $request,
        Property $property,
        Company $company,
        CityLedgerDocumentBuilder $builder,
        PropertyBusinessDate $businessDate,
        SafePdfFactory $pdfFactory,
    ): Response {
        $business = $businessDate->date($property);
        $from = $request->fromDate($business);
        $to = $request->toDate($business);
        $data = $builder->statement($property, $company, $from, $to);

        return $pdfFactory->fromView('pdf.city-ledger-statement', $data)->stream('statement-'.$this->safeName($company->name).'.pdf');
    }

    public function aging(
        StatementRangeRequest $request,
        Property $property,
        AgingReport $agingReport,
        CityLedgerDocumentBuilder $builder,
        PropertyBusinessDate $businessDate,
        SafePdfFactory $pdfFactory,
    ): Response {
        $report = $agingReport->build($property, $request->asAtDate($businessDate->date($property)));
        $data = $builder->aging($property, $report);

        return $pdfFactory->fromView('pdf.city-ledger-aging', $data)->stream('aging-'.$report->asAt.'.pdf');
    }

    private function safeName(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9\-_]/', '-', $value);
    }
}
