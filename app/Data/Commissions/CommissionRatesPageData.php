<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use Spatie\LaravelData\Data;

final class CommissionRatesPageData extends Data
{
    /**
     * @param  list<CommissionRateData>  $commissionRates
     * @param  list<array{value: string, label: string}>  $commissionServices
     */
    public function __construct(public array $commissionRates, public array $commissionServices) {}
}
