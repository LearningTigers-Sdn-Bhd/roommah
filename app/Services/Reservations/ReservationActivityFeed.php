<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationActivityData;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;

/**
 * Loads property-scoped activity log entries for a reservation in one query.
 */
final class ReservationActivityFeed
{
    /**
     * @return list<ReservationActivityData>
     */
    public function forReservation(Reservation $reservation, int $limit = 50): array
    {
        return array_values(Activity::query()
            ->where('property_id', $reservation->property_id)
            ->where('subject_type', 'reservation')
            ->where('subject_id', $reservation->id)
            ->with('causer:id,name')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(static fn (Activity $activity): ReservationActivityData => new ReservationActivityData(
                id: (int) $activity->id,
                event: (string) ($activity->event ?? ''),
                description: (string) $activity->description,
                causerName: $activity->causer !== null && isset($activity->causer->name) ? (string) $activity->causer->name : null,
                createdAt: $activity->created_at?->toIso8601String() ?? '',
            ))
            ->all());
    }
}
