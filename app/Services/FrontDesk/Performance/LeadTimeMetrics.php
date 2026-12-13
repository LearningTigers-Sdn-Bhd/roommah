<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;

/**
 * Computes average booking lead time and 4 distribution buckets for live arrivals in a period.
 * Excludes walk-ins and cancelled/no-show stays; converts created_at to property timezone and clamps negatives to 0.
 */
final class LeadTimeMetrics
{
    public function __construct(private ShareRounder $rounder) {}

    /**
     * @return array{
     *     average_days: int|null,
     *     average_unrounded: float|null,
     *     counted_units: int,
     *     buckets: list<array{key: string, label: string, count: int, share: int}>,
     * }
     */
    public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $property->loadMissing('settings');
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $live = [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];

        $rows = ReservationUnit::query()
            ->join('reservations', 'reservations.id', '=', 'reservation_units.reservation_id')
            ->leftJoin('booking_sources', 'booking_sources.id', '=', 'reservations.booking_source_id')
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', $live)
            ->whereBetween('reservation_units.arrival_date', [$from->toDateString(), $to->toDateString()])
            ->where(static fn ($q) => $q->whereNull('booking_sources.type')->orWhere('booking_sources.type', '!=', BookingSourceType::WalkIn->value))
            ->select(['reservation_units.arrival_date', 'reservations.created_at'])
            ->get();

        $buckets = ['same_day' => 0, '1_7' => 0, '8_30' => 0, '31_plus' => 0];
        $sumDays = 0;
        $count = 0;

        foreach ($rows as $row) {
            $arrival = CarbonImmutable::parse((string) $row->getAttribute('arrival_date'))->startOfDay();
            $bookedDate = CarbonImmutable::parse((string) $row->getAttribute('created_at'), 'UTC')
                ->setTimezone($timeZone)
                ->startOfDay();

            $days = max(0, (int) $bookedDate->diffInDays($arrival, false));
            $sumDays += $days;
            $count++;

            if ($days === 0) {
                $buckets['same_day']++;
            } elseif ($days <= 7) {
                $buckets['1_7']++;
            } elseif ($days <= 30) {
                $buckets['8_30']++;
            } else {
                $buckets['31_plus']++;
            }
        }

        $counts = array_values($buckets);
        $shares = $this->rounder->percentages($counts);
        $labels = [
            'same_day' => (string) __('Same day'),
            '1_7' => (string) __('1–7 days'),
            '8_30' => (string) __('8–30 days'),
            '31_plus' => (string) __('31+ days'),
        ];

        $bucketRows = [];
        $idx = 0;
        foreach ($buckets as $key => $bucketCount) {
            $bucketRows[] = [
                'key' => $key,
                'label' => $labels[$key],
                'count' => $bucketCount,
                'share' => $shares[$idx++],
            ];
        }

        $unrounded = $count > 0 ? $sumDays / $count : null;

        return [
            'average_days' => $unrounded !== null ? (int) round($unrounded) : null,
            'average_unrounded' => $unrounded,
            'counted_units' => $count,
            'buckets' => $bucketRows,
        ];
    }
}
