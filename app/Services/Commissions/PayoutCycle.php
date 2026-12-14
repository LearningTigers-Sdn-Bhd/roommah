<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use Carbon\CarbonImmutable;

final class PayoutCycle
{
    public const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    public function lastEndedOn(CarbonImmutable $day): CarbonImmutable
    {
        return ($day->day >= 16 ? $day : $day->subMonthNoOverflow())->setDay(15)->startOfDay();
    }

    public function currentEndOn(CarbonImmutable $day): CarbonImmutable
    {
        return ($day->day <= 15 ? $day : $day->addMonthNoOverflow())->setDay(15)->startOfDay();
    }

    public function startOf(CarbonImmutable $periodEnd): CarbonImmutable
    {
        return $periodEnd->subMonthNoOverflow()->addDay();
    }

    public function payoutDate(CarbonImmutable $periodEnd): CarbonImmutable
    {
        $first = $periodEnd->startOfMonth()->addMonthNoOverflow();

        return $first->isWeekend() ? $first->next(CarbonImmutable::MONDAY) : $first;
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today(self::TIME_ZONE);
    }
}
