<?php

declare(strict_types=1);

namespace App\Policies\CityLedger;

use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\Staff\PermissionEnum;
use App\Models\CityLedger\ArInvoice;
use App\Models\User;

/**
 * Voiding a credit note needs the credit note permission; voiding an invoice needs the invoice permission.
 */
final class ArInvoicePolicy
{
    public function mayVoid(User $user, ArInvoice $invoice): bool
    {
        $permission = $invoice->type === ArInvoiceType::CreditNote
            ? PermissionEnum::CityLedgerCreditNote
            : PermissionEnum::CityLedgerInvoice;

        return $user->can($permission->value);
    }
}
