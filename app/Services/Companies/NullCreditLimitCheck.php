<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Models\Companies\Company;
use App\Models\User;
use App\Services\Companies\Contracts\CreditLimitCheck;
use App\Services\Companies\Contracts\CreditLimitResult;

/**
 * Default until the city ledger binds its own answer: no limit is enforced.
 */
final class NullCreditLimitCheck implements CreditLimitCheck
{
    public function check(Company $company, string $additional = '0.00'): CreditLimitResult
    {
        return new CreditLimitResult(true, '0.00', null, $additional, '0.00');
    }

    public function recordOverride(?User $actor, Company $company, string $reason, string $action, string $additional = '0.00'): void {}
}
