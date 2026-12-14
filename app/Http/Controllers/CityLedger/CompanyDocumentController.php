<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Http\Controllers\Controller;
use App\Models\CityLedger\ArInvoice;
use App\Models\Property\Property;
use App\Services\CityLedger\CityLedgerDocumentBuilder;
use App\Support\SafePdfFactory;
use Illuminate\Http\Response;

/**
 * Renders city ledger PDFs on demand. Nothing is stored.
 */
final class CompanyDocumentController extends Controller
{
    public function invoice(Property $property, ArInvoice $invoice, CityLedgerDocumentBuilder $builder, SafePdfFactory $pdfFactory): Response
    {
        $data = $builder->invoice($property, $invoice);
        $filename = 'invoice-'.$this->safeName((string) $invoice->number).'.pdf';

        return $pdfFactory->fromView('pdf.city-ledger-invoice', $data)->stream($filename);
    }

    private function safeName(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9\-_]/', '-', $value);
    }
}
