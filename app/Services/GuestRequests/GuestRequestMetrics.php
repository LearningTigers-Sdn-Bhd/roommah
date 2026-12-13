<?php

declare(strict_types=1);

namespace App\Services\GuestRequests;

use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Shared read service computing median resolution time (actual clock seconds,
 * grouped by resolved_business_date, excluding cancelled requests) and open backlog
 * for Dashboard and future Reports reuse.
 */
final class GuestRequestMetrics
{
    /**
     * @return array<string, array{median_seconds: int|null, resolved_count: int, open_count: int, oldest_open_at: string|null}>
     */
    public function forPeriod(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $resolvedRows = DB::table('guest_requests')
            ->selectRaw('type, COUNT(*)::int AS resolved_count, ROUND(percentile_cont(0.5) WITHIN GROUP (ORDER BY EXTRACT(EPOCH FROM (resolved_at - opened_at))))::bigint AS median_seconds')
            ->where('property_id', $property->id)
            ->where('status', GuestRequestStatus::Resolved->value)
            ->whereBetween('resolved_business_date', [$fromDate, $toDate])
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        $openRows = DB::table('guest_requests')
            ->selectRaw('type, COUNT(*)::int AS open_count, MIN(opened_at) AS oldest_open_at')
            ->where('property_id', $property->id)
            ->whereIn('status', [GuestRequestStatus::Open->value, GuestRequestStatus::InProgress->value])
            ->whereBetween('opened_business_date', [$fromDate, $toDate])
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        $metrics = [];

        foreach ([GuestRequestType::Complaint, GuestRequestType::Housekeeping] as $type) {
            $key = $type->value;
            $resolved = $resolvedRows->get($key);
            $open = $openRows->get($key);

            $metrics[$key] = [
                'median_seconds' => $resolved !== null && $resolved->median_seconds !== null
                    ? (int) $resolved->median_seconds
                    : null,
                'resolved_count' => $resolved !== null ? (int) $resolved->resolved_count : 0,
                'open_count' => $open !== null ? (int) $open->open_count : 0,
                'oldest_open_at' => $open !== null && $open->oldest_open_at !== null
                    ? CarbonImmutable::parse((string) $open->oldest_open_at)->toIso8601String()
                    : null,
            ];
        }

        return $metrics;
    }
}
