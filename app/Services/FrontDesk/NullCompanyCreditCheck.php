<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Models\Companies\Company;
use App\Models\User;
use App\Services\FrontDesk\Contracts\CompanyCreditCheck;

/**
 * Default binding until Phase 19 Company Credit Control ships.
 * Reports credit-limit enforcement as inactive (never manufactures an evaluated credit check).
 */
final class NullCompanyCreditCheck implements CompanyCreditCheck
{
    public function isEnforced(): bool
    {
        return false;
    }

    public function isAllowed(Company $company): bool
    {
        return true;
    }

    public function recordOverride(?User $actor, Company $company, string $reason, string $action): void {}
}
