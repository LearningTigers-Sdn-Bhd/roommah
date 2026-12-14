<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Requests\CityLedger\StatementRangeRequest;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\CityLedger\CityLedgerDocumentBuilder;
use App\Services\Reservations\ConfirmationLetterBuilder;
use App\Support\SafePdfFactory;
use Illuminate\Http\Response;

/**
 * Portal PDFs: an invoice, a receipt and the statement. Every document is looked up through the link's company,
 * so another company's document answers 404.
 */
final class PortalDocumentController extends Controller
{
    public function invoice(Property $property, ArInvoice $invoice, CityLedgerDocumentBuilder $builder, SafePdfFactory $pdfFactory): Response
    {
        $this->assertInvoice($invoice, $this->company());

        $data = $builder->invoice($property, $invoice);

        return $pdfFactory->fromView('pdf.city-ledger-invoice', $data)->stream('invoice-'.$this->safe($invoice->number).'.pdf');
    }

    public function receipt(Property $property, ArPayment $payment, CityLedgerDocumentBuilder $builder, SafePdfFactory $pdfFactory): Response
    {
        $this->assertPayment($payment, $this->company());

        $data = $builder->receipt($property, $payment);

        return $pdfFactory->fromView('pdf.city-ledger-receipt', $data)->stream('receipt-'.$this->safe($payment->receipt_number).'.pdf');
    }

    public function statement(
        StatementRangeRequest $request,
        Property $property,
        CityLedgerDocumentBuilder $builder,
        PropertyBusinessDate $businessDate,
        SafePdfFactory $pdfFactory,
    ): Response {
        $company = $this->company();
        $business = $businessDate->date($property);
        $data = $builder->statement($property, $company, $request->fromDate($business), $request->toDate($business));

        return $pdfFactory->fromView('pdf.city-ledger-statement', $data)->stream('statement-'.$this->safe($company->name).'.pdf');
    }

    public function confirmation(Property $property, Reservation $reservation, ConfirmationLetterBuilder $builder, SafePdfFactory $pdfFactory): Response
    {
        $company = $this->company();
        abort_unless($reservation->company_id === $company->id && $reservation->property_id === $company->property_id, 404);

        // A company booking's letter carries no prices.
        return $pdfFactory->fromView('pdf.confirmation-letter', $builder->build($property, $reservation))
            ->stream('confirmation-'.$this->safe($reservation->reference).'.pdf');
    }

    private function assertInvoice(ArInvoice $invoice, Company $company): void
    {
        abort_unless($invoice->company_id === $company->id && $invoice->property_id === $company->property_id, 404);
    }

    private function assertPayment(ArPayment $payment, Company $company): void
    {
        abort_unless($payment->company_id === $company->id && $payment->property_id === $company->property_id, 404);
    }

    private function company(): Company
    {
        $link = EnsurePortalAccess::link(request());

        if (! $link instanceof CompanyUser) {
            abort(404);
        }

        return $link->company;
    }

    private function safe(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9\-_]/', '-', $value);
    }
}
