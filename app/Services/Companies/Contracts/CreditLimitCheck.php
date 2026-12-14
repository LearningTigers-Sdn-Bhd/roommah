<?php

declare(strict_types=1);

namespace App\Services\Companies\Contracts;

use App\Models\Companies\Company;
use App\Models\User;

/**
 * Contract owned by Companies so reservations, front desk and the portal can ask about a company's credit limit
 * without depending on the city ledger module. The city ledger binds the real implementation.
 */
interface CreditLimitCheck
{
    /**
     * Whether the company stays under its limit with the additional liability this action creates.
     * A null limit always passes.
     */
    public function check(Company $company, string $additional = '0.00'): CreditLimitResult;

    /**
     * Records that a permitted user passed the check on purpose.
     */
    public function recordOverride(?User $actor, Company $company, string $reason, string $action, string $additional = '0.00'): void;
}
