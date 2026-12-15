<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Reports\ReportKey;
use App\Features\Facilities;
use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilitySlotCrew;
use App\Models\Property\Property;
use Laravel\Pennant\Feature;

final class FacilityBookingsReport extends ExtrasReport
{
    public function __construct(private UnitRoomLabels $source) {}

    public function key(): ReportKey
    {
        return ReportKey::FacilityBookings;
    }

    public function label(): string
    {
        return __('Facility bookings');
    }

    public function available(Property $property): bool
    {
        return Feature::for($property)->active(Facilities::class);
    }

    public function maxRangeDays(): int
    {
        return 31;
    }

    protected function headings(): array
    {
        return ['date' => __('Date'), 'facility' => __('Facility'), 'time' => __('Time'), 'status' => __('Status'), 'reservation' => __('Reservation'), 'room' => __('Room'), 'tour' => __('Tour'), 'guide' => __('Guide'), 'boat' => __('Boat'), 'boatman' => __('Boatman'), 'unit' => __('Unit'), 'quantity' => __('Quantity'), 'capacity' => __('Booked / capacity'), 'total' => __('Booked')];
    }

    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $rows = [];
        $bookings = FacilityBooking::query()->where('property_id', $property->id)
            ->whereBetween('booking_date', [$filters->from, $filters->to])->with(['facility', 'reservation', 'event', 'tourRatePlan'])
            ->orderBy('booking_date')->orderBy('facility_id')->orderBy('starts_at')->orderBy('ends_at')->orderBy('id')->get();
        $crew = FacilitySlotCrew::query()->where('property_id', $property->id)->whereBetween('slot_date', [$filters->from, $filters->to])
            ->with(['guide', 'boatman', 'boat'])->get()->keyBy(fn (FacilitySlotCrew $slot): string => $slot->facility_id.':'.$slot->slot_date->toDateString().':'.$slot->starts_at.':'.$slot->ends_at);
        $rooms = $this->source->forUnits(array_values(array_map('intval', $bookings->pluck('reservation_unit_id')->filter()->unique()->all())));
        $groups = $bookings->groupBy(fn (FacilityBooking $b): string => $b->facility_id.':'.$b->booking_date->toDateString().':'.$b->starts_at.':'.$b->ends_at);
        foreach ($groups as $key => $group) {
            $slot = $crew->get($key);
            $used = $group->reject(fn (FacilityBooking $b): bool => $b->status === FacilityBookingStatus::Cancelled)->sum('quantity');
            foreach ($group as $b) {
                $rows[$b->id] = ['date' => $b->booking_date->toDateString(), 'facility' => $b->facility->name,
                    'time' => substr($b->starts_at, 0, 5).'–'.substr($b->ends_at, 0, 5), 'status' => $b->status->label(),
                    'reservation' => $b->reservation->reference ?? $b->event->number ?? '', 'room' => $rooms[$b->reservation_unit_id ?? 0] ?? '',
                    'tour' => $b->tourRatePlan->name ?? '', 'guide' => $slot->guide->name ?? '', 'boat' => $slot->boat->name ?? '', 'boatman' => $slot->boatman->name ?? '',
                    'unit' => $b->booked_by->label(), 'quantity' => $b->quantity, 'capacity' => $used.' / '.$b->facility->capacity,
                    'total' => $b->status === FacilityBookingStatus::Cancelled ? 0 : $b->quantity];
            }
        }

        return $this->selected($rows, $rowKeys);
    }
}
