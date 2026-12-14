<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;

/**
 * Says why an AR invoice cannot be voided, in the words staff need: the credit notes to void and the payments
 * to reverse first. Null when it can. Reads only.
 */
final class ArInvoiceVoidCheck
{
    public function __construct(private ArInvoiceBalance $arInvoiceBalance) {}

    public function blockedBy(ArInvoice $invoice): ?string
    {
        if ($invoice->status === ArInvoiceStatus::Void) {
            return __('This document is already void.');
        }

        if ($invoice->type === ArInvoiceType::CreditNote) {
            return null;
        }

        $notes = array_values($invoice->creditNotes()
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->orderBy('id')
            ->pluck('number')
            ->all());

        $receipts = $this->arInvoiceBalance->activeReceiptNumbers($invoice);
        $reasons = [];

        if ($notes !== []) {
            $reasons[] = trans_choice(
                '{1} Void credit note :numbers first.|[2,*] Void credit notes :numbers first.',
                count($notes),
                ['numbers' => implode(', ', $notes)],
            );
        }

        if ($receipts !== []) {
            $reasons[] = trans_choice(
                '{1} Reverse payment :receipts first.|[2,*] Reverse payments :receipts first.',
                count($receipts),
                ['receipts' => implode(', ', $receipts)],
            );
        }

        if ($reasons === []) {
            return $invoice->status === ArInvoiceStatus::Open ? null : (string) __('This invoice is not open.');
        }

        return implode(' ', $reasons);
    }
}
