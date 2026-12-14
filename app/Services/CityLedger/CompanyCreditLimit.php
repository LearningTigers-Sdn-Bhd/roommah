<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Companies\Contracts\CreditLimitCheck;
use App\Services\Companies\Contracts\CreditLimitResult;
use Brick\Math\BigDecimal;

/**
 * The real credit limit check: exposure plus the new liability against `companies.credit_limit`. It logs an
 * override on the company when a permitted user chooses to pass it.
 */
final class CompanyCreditLimit implements CreditLimitCheck
{
    public function __construct(private CreditCheck $creditCheck) {}

    public function check(Company $company, string $additional = '0.00'): CreditLimitResult
    {
        $result = $this->creditCheck->check($company, $additional);

        return new CreditLimitResult(
            allowed: $result->allowed,
            exposure: $result->exposure,
            limit: $result->limit,
            additional: $result->additional,
            overBy: $result->overBy,
        );
    }

    public function recordOverride(?User $actor, Company $company, string $reason, string $action, string $additional = '0.00'): void
    {
        $figures = $this->creditCheck->check($company, $additional);

        activity()
            ->performedOn($company)
            ->causedBy($actor)
            ->event('credit.overridden')
            ->withProperties([
                'property_id' => $company->property_id,
                'action' => $action,
                'exposure' => $figures->exposure,
                'limit' => $figures->limit,
                'additional' => (string) BigDecimal::of($additional)->toScale(2),
                'over_by' => $figures->overBy,
                'reason' => $reason,
            ])
            ->tap(static function (Activity $activity) use ($company): void {
                $activity->property_id = $company->property_id;
            })
            ->log('Company credit limit overridden');
    }
}
