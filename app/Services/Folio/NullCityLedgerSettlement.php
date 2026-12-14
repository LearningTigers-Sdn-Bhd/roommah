<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Models\Folio\Folio;
use App\Services\Folio\Contracts\CityLedgerSettlement;

/**
 * Default until the city ledger module binds its own answer.
 */
final class NullCityLedgerSettlement implements CityLedgerSettlement
{
    public function canSettle(Folio $folio): bool
    {
        return false;
    }

    public function creditWarning(Folio $folio): ?string
    {
        return null;
    }
}
