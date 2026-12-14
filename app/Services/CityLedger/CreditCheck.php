<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Models\Companies\Company;
use Brick\Math\BigDecimal;

/**
 * Asks whether an action keeps a company under its credit limit. A null limit always passes. Writes nothing; the
 * caller decides what a refusal means and whether an override applies.
 */
final class CreditCheck
{
    public function __construct(private CreditExposure $creditExposure) {}

    public function check(Company $company, string $additional = '0.00'): CreditCheckResult
    {
        $figures = $this->creditExposure->forCompany($company);
        $additional = (string) BigDecimal::of($additional)->toScale(2);

        if ($figures['limit'] === null) {
            return new CreditCheckResult(true, $figures['exposure'], null, $additional, '0.00');
        }

        $over = BigDecimal::of($figures['exposure'])->plus($additional)->minus($figures['limit']);
        $allowed = $over->isNegativeOrZero();

        return new CreditCheckResult(
            allowed: $allowed,
            exposure: $figures['exposure'],
            limit: $figures['limit'],
            additional: $additional,
            overBy: $allowed ? '0.00' : (string) $over->toScale(2),
        );
    }
}
