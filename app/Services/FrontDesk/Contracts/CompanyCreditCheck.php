<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Contracts;

use App\Models\Companies\Company;
use App\Models\User;

/**
 * Extension point for Phase 19 Company Credit Control.
 */
interface CompanyCreditCheck
{
    public function isEnforced(): bool;

    public function isAllowed(Company $company): bool;

    public function recordOverride(?User $actor, Company $company, string $reason, string $action): void;
}
