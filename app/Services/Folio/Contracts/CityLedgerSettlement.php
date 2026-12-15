<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use App\Models\Folio\Folio;

/**
 * Contract owned by Folio so front desk code can ask whether a folio can be settled to a company's account
 * without depending on the city ledger module.
 */
interface CityLedgerSettlement
{
    /**
     * Whether this folio may be settled right now: open, company-paid, direct billing on, and something owed.
     */
    public function canSettle(Folio $folio): bool;

    /**
     * A warning to show before settling a company that is over its credit limit, or null.
     */
    public function creditWarning(Folio $folio): ?string;

    public function invoiceId(Folio $folio): ?int;
}
