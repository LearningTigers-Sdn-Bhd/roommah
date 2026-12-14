<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Models\Property\Property;
use App\Services\FrontDesk\Performance\AuditedDailyStatsProvider;
use App\Services\FrontDesk\Performance\DailyStatRow;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class StoredAuditedDailyStatsProvider implements AuditedDailyStatsProvider
{
    /** @return array<string, DailyStatRow> */
    public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->closed($property)->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('business_date')->get(['business_date', 'rooms_available', 'beds_available', 'rooms_sold', 'beds_sold', 'complimentary_sold', 'room_revenue']);
        $stats = [];

        foreach ($rows as $row) {
            $date = (string) $row->business_date;
            $sold = (int) $row->rooms_sold + (int) $row->beds_sold;
            $stats[$date] = new DailyStatRow($date, (int) $row->rooms_available + (int) $row->beds_available, $sold,
                $sold - (int) $row->complimentary_sold, BigDecimal::of((string) $row->room_revenue));
        }

        return $stats;
    }

    public function earliestDate(Property $property): ?CarbonImmutable
    {
        $date = $this->closed($property)->min('business_date');

        return is_string($date) ? CarbonImmutable::parse($date) : null;
    }

    private function closed(Property $property): Builder
    {
        return DB::table('daily_statistics')->where('daily_statistics.property_id', $property->id)
            ->join('business_dates', static fn ($join) => $join->on('business_dates.property_id', '=', 'daily_statistics.property_id')
                ->on('business_dates.date', '=', 'daily_statistics.business_date'))
            ->where('business_dates.status', BusinessDateStatus::Closed->value);
    }
}
