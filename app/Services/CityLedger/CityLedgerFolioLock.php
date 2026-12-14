<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Folio\Folio;
use App\Services\Folio\Contracts\FolioLock;

/**
 * A folio with a live city ledger invoice cannot be reopened: correct the invoice with a credit note, or void
 * the invoice and reopen in one step. The message names the invoice.
 */
final class CityLedgerFolioLock implements FolioLock
{
    public function lockReason(Folio $folio): ?string
    {
        $invoice = ArInvoice::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->where('type', ArInvoiceType::Invoice->value)
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->orderBy('id')
            ->first(['number']);

        return $invoice === null
            ? null
            : (string) __('Invoice :number is issued for this folio. Issue a credit note, or void the invoice and reopen.', [
                'number' => $invoice->number,
            ]);
    }
}
