<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Enums\Facilities\FacilityBookingStatus;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class FacilityTimeline
{
    /** @return array<string, mixed> */
    public function forWindow(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $bookedDays = FacilityBooking::query()->where('property_id', $property->id)->live()
            ->whereBetween('booking_date', [$from->toDateString(), $to->toDateString()])
            ->get(['facility_id', 'booking_date', 'starts_at', 'ends_at', 'status', 'private', 'quantity'])
            ->groupBy(['facility_id', fn (FacilityBooking $booking): string => $booking->booking_date->toDateString()]);
        $facilities = Facility::query()->where('property_id', $property->id)
            ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $bookedDays->keys()))
            ->ordered()->get();

        $rows = $cells = [];
        foreach ($facilities as $facility) {
            $rows[] = $this->row($facility);
            foreach ($bookedDays->get($facility->id, []) as $date => $bookings) {
                $booked = $this->peak($bookings, $facility->capacity);
                $cells[] = [
                    'facilityId' => $facility->id, 'date' => $date, 'booked' => $booked,
                    'full' => $booked >= $facility->capacity, 'bookings' => $bookings->count(),
                    'tentative' => $bookings->where('status', FacilityBookingStatus::Tentative)->count(),
                ];
            }
        }

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'rows' => $rows, 'cells' => $cells];
    }

    /** @return array{id: int, name: string, kind: string, bookedBy: string, capacity: int, active: bool, unit: string} */
    public function row(Facility $facility): array
    {
        return [
            'id' => $facility->id, 'name' => $facility->name, 'kind' => $facility->kind->value,
            'bookedBy' => $facility->booked_by->value, 'capacity' => $facility->capacity,
            'active' => $facility->active, 'unit' => $facility->booked_by->unit($facility->capacity),
        ];
    }

    /** @param Collection<int, FacilityBooking> $bookings */
    private function peak(Collection $bookings, int $capacity): int
    {
        $changes = [];
        foreach ($bookings as $booking) {
            if ($booking->status !== FacilityBookingStatus::Confirmed) {
                continue;
            }
            $places = $booking->private ? $capacity : $booking->quantity;
            $changes[$booking->starts_at] = ($changes[$booking->starts_at] ?? 0) + $places;
            $changes[$booking->ends_at] = ($changes[$booking->ends_at] ?? 0) - $places;
        }

        ksort($changes);
        $booked = $peak = 0;
        foreach ($changes as $change) {
            $booked += $change;
            $peak = max($peak, $booked);
        }

        return $peak;
    }
}
