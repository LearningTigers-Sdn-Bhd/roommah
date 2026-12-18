<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Dashboard;

use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;

/**
 * Counts reservations and live units booked on the property's business date (respecting property timezone boundaries).
 */
final class TodayBookings
{
    /**
     * @return array{reservations: int, units: int, rows: list<array<string, mixed>>}
     */
    public function forDate(Property $property, CarbonImmutable $businessDate, bool $canViewGuests): array
    {
        $property->loadMissing('settings');
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $start = CarbonImmutable::parse($businessDate->toDateString(), $timeZone);

        $liveStatuses = array_map(static fn (UnitStatus $s): string => $s->value, [
            UnitStatus::Confirmed,
            UnitStatus::CheckedIn,
            UnitStatus::CheckedOut,
        ]);

        $units = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->whereIn('status', $liveStatuses)
            ->selectRaw('reservation_id, COUNT(*) AS unit_count, MIN(arrival_date) AS arrival, MAX(departure_date) AS departure')
            ->groupBy('reservation_id');

        $bookings = Reservation::query()
            ->where('reservations.property_id', $property->id)
            ->where('reservations.created_at', '>=', $start->utc())
            ->where('reservations.created_at', '<', $start->addDay()->utc())
            ->joinSub($units, 'stays', 'stays.reservation_id', '=', 'reservations.id');

        $totals = (clone $bookings)->toBase()->selectRaw('COUNT(*) AS reservations, SUM(unit_count) AS units')->first();
        if ($canViewGuests) {
            $bookings->with(['booker' => static fn ($q) => $q->where('property_id', $property->id)->select('id', 'full_name')]);
        }

        $rows = $bookings->latest('reservations.created_at')->orderByDesc('reservations.id')->limit(10)
            ->get(['reservations.id', 'reference', 'booker_guest_id', 'reservations.created_at', 'unit_count', 'arrival', 'departure'])
            ->map(static fn (Reservation $r): array => [
                'id' => $r->id,
                'reference' => $r->reference,
                'guest' => $canViewGuests ? $r->booker?->full_name : null,
                'created' => $r->created_at?->setTimezone($timeZone)->format('H:i'),
                'units' => (int) $r->getAttribute('unit_count'),
                'arrival' => $r->getAttribute('arrival'),
                'departure' => $r->getAttribute('departure'),
            ])->all();

        return [
            'reservations' => (int) ($totals->reservations ?? 0),
            'units' => (int) ($totals->units ?? 0),
            'rows' => array_values($rows),
        ];
    }
}
