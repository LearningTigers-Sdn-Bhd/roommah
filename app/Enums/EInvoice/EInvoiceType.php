<?php

declare(strict_types=1);

namespace App\Enums\EInvoice;

/** LHDN document type codes used here: invoice, credit note and refund note. */
enum EInvoiceType: string
{
    case Invoice = '01';
    case CreditNote = '02';
    case RefundNote = '04';
}
