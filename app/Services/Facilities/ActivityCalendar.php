<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Data\Facilities\ActivitySlotData;
use App\Enums\Facilities\FacilityKind;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBoat;
use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilityGuide;
use App\Models\Facilities\FacilitySlotCrew;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class ActivityCalendar
{
    public function __construct(private CurrentBusinessDate $businessDate, private PropertyToday $today) {}

    /** @return array<string, mixed> */
    public function forWeek(Property $property, ?string $selectedDate, string $view): array
    {
        $today = $this->businessDate->date($property) ?? $this->today->date($property);
        $date = $selectedDate === null ? $today : CarbonImmutable::parse($selectedDate);
        $from = $date->startOfWeek(CarbonInterface::MONDAY);
        $to = $from->addDays(6);
        $facilities = Facility::query()->where('property_id', $property->id)->activities()->ordered()
            ->with(['sessions' => fn ($query) => $query->where('property_id', $property->id)->ordered()])->get();
        $bookings = FacilityBooking::query()->where('property_id', $property->id)
            ->whereHas('facility', fn ($query) => $query->where('property_id', $property->id)->activities())
            ->whereBetween('booking_date', [$from->toDateString(), $to->toDateString()])->live()
            ->get(['facility_id', 'booking_date', 'starts_at', 'ends_at', 'quantity']);
        $crews = $this->crews($property->id, $from->toDateString(), $to->toDateString());
        $bookingsByDay = [];
        foreach ($bookings as $booking) {
            $bookingsByDay[$booking->booking_date->toDateString()][$booking->facility_id][] = $booking;
        }

        $slots = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $key = $day->toDateString();
            foreach ($facilities as $facility) {
                array_push($slots, ...$this->slots($facility, $key, $bookingsByDay[$key][$facility->id] ?? [], $crews[$key][$facility->id] ?? []));
            }
        }

        return [
            'date' => $date->toDateString(), 'view' => $view, 'from' => $from->toDateString(),
            'to' => $to->toDateString(), 'today' => $today->toDateString(), 'slots' => $slots,
            'activities' => $facilities->map(fn (Facility $facility): array => [
                'id' => $facility->id, 'name' => $facility->name, 'active' => $facility->active,
                'sessions' => $facility->sessions->map(fn ($session): array => [
                    'startsAt' => substr($session->starts_at, 0, 5), 'endsAt' => substr($session->ends_at, 0, 5),
                ])->all(),
            ])->all(),
            ...$this->roster($property->id, $slots),
        ];
    }

    /**
     * @param  iterable<FacilityBooking>  $bookings
     * @return list<ActivitySlotData>
     */
    public function forDay(Facility $facility, string $date, iterable $bookings): array
    {
        if ($facility->kind !== FacilityKind::Activity) {
            return [];
        }

        $facility->load(['sessions' => fn ($query) => $query->where('property_id', $facility->property_id)->ordered()]);
        $crews = $this->crews($facility->property_id, $date, $date, $facility->id);

        return $this->slots($facility, $date, $bookings, $crews[$date][$facility->id] ?? []);
    }

    /**
     * @param  iterable<FacilityBooking>  $bookings
     * @param  array<string, FacilitySlotCrew>  $crews
     * @return list<ActivitySlotData>
     */
    private function slots(Facility $facility, string $date, iterable $bookings, array $crews): array
    {
        $times = [];
        if ($facility->active) {
            foreach ($facility->sessions as $session) {
                $times[$session->starts_at.'|'.$session->ends_at] = ['session' => true, 'booked' => 0, 'bookings' => 0];
            }
        }

        foreach ($bookings as $booking) {
            $key = $booking->starts_at.'|'.$booking->ends_at;
            $times[$key] ??= ['session' => false, 'booked' => 0, 'bookings' => 0];
            $times[$key]['booked'] += $booking->quantity;
            $times[$key]['bookings']++;
        }

        ksort($times);
        $slots = [];
        foreach ($times as $key => $time) {
            [$startsAt, $endsAt] = explode('|', $key);
            $slots[] = new ActivitySlotData($facility, $date, $startsAt, $endsAt, $time['session'], $time['booked'], $time['bookings'], $crews[$key] ?? null);
        }

        return $slots;
    }

    /** @return array<string, array<int, array<string, FacilitySlotCrew>>> */
    private function crews(int $propertyId, string $from, string $to, ?int $facilityId = null): array
    {
        $crews = [];
        foreach (FacilitySlotCrew::query()->where('property_id', $propertyId)->whereBetween('slot_date', [$from, $to])
            ->when($facilityId !== null, fn ($query) => $query->where('facility_id', $facilityId))->get() as $crew) {
            $crews[$crew->slot_date->toDateString()][$crew->facility_id][$crew->starts_at.'|'.$crew->ends_at] = $crew;
        }

        return $crews;
    }

    /**
     * @param  list<ActivitySlotData>  $slots
     * @return array{guides: list<array{id: int, name: string, active: bool}>, boats: list<array{id: int, name: string, active: bool, seats: ?int}>}
     */
    private function roster(int $propertyId, array $slots): array
    {
        $guideIds = $boatIds = [];
        foreach ($slots as $slot) {
            foreach ([$slot->guideId, $slot->boatmanId] as $personId) {
                if ($personId !== null) {
                    $guideIds[$personId] = $personId;
                }
            }
            if ($slot->boatId !== null) {
                $boatIds[$slot->boatId] = $slot->boatId;
            }
        }

        return [
            'guides' => array_values(FacilityGuide::withTrashed()->where('property_id', $propertyId)
                ->where(fn ($query) => $query->where(fn ($active) => $active->where('active', true)->whereNull('deleted_at'))->orWhereIn('id', $guideIds))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'active', 'deleted_at'])
                ->map(fn (FacilityGuide $guide): array => ['id' => $guide->id, 'name' => $guide->name, 'active' => $guide->active && ! $guide->trashed()])->all()),
            'boats' => array_values(FacilityBoat::withTrashed()->where('property_id', $propertyId)
                ->where(fn ($query) => $query->where(fn ($active) => $active->where('active', true)->whereNull('deleted_at'))->orWhereIn('id', $boatIds))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'active', 'deleted_at', 'seats'])
                ->map(fn (FacilityBoat $boat): array => ['id' => $boat->id, 'name' => $boat->name, 'active' => $boat->active && ! $boat->trashed(), 'seats' => $boat->seats])->all()),
        ];
    }
}
