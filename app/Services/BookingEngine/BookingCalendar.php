<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Data\Rates\RateCalendarCellData;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\RateCalendarService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The lowest price and closed dates for guests choosing dates. A date is open when a public plan sells a room type with
 * rooms left on it, and is inside the booking window. A package cell holds the price of a whole stay, so it opens the
 * date but gives no nightly price. It reads only, and looks at one night at a time: `offers` decides whether a stay can
 * be booked.
 */
final class BookingCalendar
{
    public function __construct(
        private RateCalendarService $rateCalendar,
        private AvailabilityService $availability,
        private BookingWindow $window,
        private PropertyToday $propertyToday,
    ) {}

    /**
     * @return list<BookingCalendarDay>
     */
    public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $property->loadMissing('settings');
        $bookablePlanIds = RatePlan::query()->where('property_id', $property->id)->bookableOnline()->pluck('id')->all();
        $today = $this->propertyToday->date($property);
        $calendar = $this->rateCalendar->forRange($property, $from, $to, $today, $property->settings->currency);
        $roomTypeIds = array_map(static fn ($row): int => $row->id, $calendar->roomTypes);
        $roomTypes = RoomType::query()->where('property_id', $property->id)->whereIn('id', $roomTypeIds)->get()->keyBy('id');
        $nights = $this->availability->nightsForRoomTypes($roomTypes->values()->all(), $from, $to->addDay());
        /** @var array<string, BigDecimal|null> $open */
        $open = [];

        foreach ($calendar->roomTypes as $row) {
            $hasRooms = $this->datesWithRooms($nights[$row->id] ?? []);

            foreach ($row->plans as $plan) {
                if (! in_array($plan->id, $bookablePlanIds, true)) {
                    continue;
                }

                foreach ($plan->cells as $cell) {
                    if ($this->sells($cell) && isset($hasRooms[$cell->date])) {
                        $price = BigDecimal::of((string) $cell->amount);
                        $lowest = $open[$cell->date] ?? null;
                        $open[$cell->date] = $lowest === null || $price->isLessThan($lowest) ? $price : $lowest;
                    }
                }
            }
        }

        $days = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $isOpen = array_key_exists($key, $open) && $this->window->containsFrom($today, $date);
            $days[] = new BookingCalendarDay($key, $isOpen && $open[$key] !== null ? (string) $open[$key]->toScale(2) : null, ! $isOpen);
        }

        return $days;
    }

    private function sells(RateCalendarCellData $cell): bool
    {
        return $cell->amount !== null && ! $cell->stopSell;
    }

    /**
     * @param  list<NightAvailability>  $nights
     * @return array<string, true>
     */
    private function datesWithRooms(array $nights): array
    {
        $dates = [];

        foreach ($nights as $night) {
            if ($night->available > 0) {
                $dates[$night->date->toDateString()] = true;
            }
        }

        return $dates;
    }
}
