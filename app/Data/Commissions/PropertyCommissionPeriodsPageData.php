<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use Spatie\LaravelData\Data;

final class PropertyCommissionPeriodsPageData extends Data
{
    /**
     * @param  array{code: string, name: string}  $property
     * @param  list<PropertyCommissionServiceData>  $commissionServices
     * @param  list<PropertyCommissionPeriodData>  $commissionHistory
     */
    public function __construct(public array $property, public array $commissionServices, public array $commissionHistory) {}
}
