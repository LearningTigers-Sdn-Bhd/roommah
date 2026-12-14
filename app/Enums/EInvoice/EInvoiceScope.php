<?php

declare(strict_types=1);

namespace App\Enums\EInvoice;

enum EInvoiceScope: string
{
    /** One closed folio, sent with the buyer's own tax details. */
    case Folio = 'folio';
    /** A City ledger invoice for a company: the stay's own lines, under the invoice number. */
    case CityLedger = 'city_ledger';
    /** A monthly general public summary. Its lines are stays, not folios' own buyers. */
    case Monthly = 'monthly';
    case CreditNote = 'credit_note';
}
