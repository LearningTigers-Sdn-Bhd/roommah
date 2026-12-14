<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Data\Onboarding\AdminDashboardSummaryData;
use App\Data\Property\PropertySummaryData;
use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AdminDashboardSummary
{
    public function __invoke(): AdminDashboardSummaryData
    {
        $counts = Property::query()->groupBy('status')->selectRaw('status, count(*) AS count')->pluck('count', 'status');
        $statuses = array_map(static fn (PropertyStatus $status): array => [
            'status' => $status->value,
            'count' => (int) ($counts[$status->value] ?? 0),
            'url' => route('admin.properties.index', ['status' => $status], absolute: false),
        ], PropertyStatus::cases());

        $recent = Property::query()->orderByRaw('greatest(created_at, went_live_at) DESC NULLS LAST')->orderByDesc('id')
            ->limit(5)->get(['id', 'code', 'name', 'status', 'created_at', 'went_live_at'])
            ->map(static function (Property $property): array {
                $wentLive = $property->went_live_at !== null && $property->went_live_at->gte($property->created_at ?? $property->went_live_at);

                return [
                    'property' => PropertySummaryData::fromProperty($property),
                    'change' => $wentLive ? 'went_live' : 'signed_up',
                    'at' => ($wentLive ? $property->went_live_at : $property->created_at)?->toIso8601String() ?? '',
                    'url' => route('admin.properties.show', $property, absolute: false),
                ];
            });

        return new AdminDashboardSummaryData((int) $counts->sum(), $statuses, $this->growth(), array_values($recent->all()));
    }

    /** @return list<array{month: string, signUps: int, goLives: int}> */
    private function growth(): array
    {
        $month = now('Asia/Kuala_Lumpur')->startOfMonth();
        $start = $month->subMonths(5);
        $end = $month->addMonth();
        $created = $this->monthCounts('created_at', $start, $end);
        $live = $this->monthCounts('went_live_at', $start, $end);
        $rows = [];

        for ($day = $start; $day->lt($end); $day = $day->addMonth()) {
            $key = $day->format('Y-m');
            $rows[] = ['month' => $key, 'signUps' => (int) ($created[$key] ?? 0), 'goLives' => (int) ($live[$key] ?? 0)];
        }

        return $rows;
    }

    /**
     * @param  'created_at'|'went_live_at'  $column
     * @return array<string, mixed>
     */
    private function monthCounts(string $column, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return DB::table('properties')->where($column, '>=', $start->utc()->toDateTimeString())
            ->where($column, '<', $end->utc()->toDateTimeString())
            ->selectRaw("to_char({$column} AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuala_Lumpur', 'YYYY-MM') AS month, count(*) AS count")
            ->groupBy('month')->pluck('count', 'month')->all();
    }
}
