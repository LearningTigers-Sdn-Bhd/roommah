<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\Folio\FolioStatus;
use App\Models\CityLedger\ArInvoice;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArDocumentSnapshot;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Makes the invoice of a Closed folio a company pays from the folio's issued number and balance. A folio has one
 * live invoice, so calling it again returns that invoice and writes nothing.
 */
final class CreateArInvoiceFromFolio
{
    public function __construct(private ArDocumentSnapshot $snapshot) {}

    public function __invoke(User $actor, Folio $folio, string $amount, CarbonImmutable $issuedOn): ArInvoice
    {
        if ($folio->status !== FolioStatus::Closed || $folio->invoice_number === null || $folio->payer_company_id === null) {
            throw new InvalidArgumentException('An AR invoice needs a Closed folio with an invoice number and a company payer.');
        }

        $existing = ArInvoice::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->where('type', ArInvoiceType::Invoice->value)
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $company = Company::query()
            ->where('property_id', $folio->property_id)
            ->findOrFail($folio->payer_company_id);

        $invoice = new ArInvoice([
            'company_id' => $company->id,
            'folio_id' => $folio->id,
            'type' => ArInvoiceType::Invoice,
            'number' => $folio->invoice_number,
            'issued_on' => $issuedOn,
            'due_on' => $issuedOn->addDays($company->payment_terms_days ?? 0),
            'amount' => $amount,
            'created_by' => $actor->id,
            'document' => $this->snapshot->take($folio->property()->firstOrFail(), $company, $folio),
        ]);
        $invoice->property_id = $folio->property_id;
        $invoice->save();

        activity()
            ->performedOn($company)
            ->causedBy($actor)
            ->event('ar_invoice.created')
            ->withProperties([
                'property_id' => $folio->property_id,
                'ar_invoice_id' => $invoice->id,
                'folio_id' => $folio->id,
                'number' => $invoice->number,
                'amount' => $amount,
                'due_on' => (string) $invoice->due_on?->toDateString(),
            ])
            ->tap(static function (Activity $activity) use ($folio): void {
                $activity->property_id = $folio->property_id;
            })
            ->log('City ledger invoice created');

        return $invoice->refresh();
    }
}
