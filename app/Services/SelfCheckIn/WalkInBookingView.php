<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingOffers;
use Illuminate\Support\Facades\DB;

final class WalkInBookingView
{
    public function __construct(private WalkInAvailability $availability, private BookingOffers $offers) {}

    /**
     * @param  list<int>  $ages
     * @return list<array<string, mixed>>
     */
    public function search(Property $property, int $nights, int $adults, array $ages, string $nationality): array
    {
        $arrival = $this->availability->day($property);
        $departure = $arrival->addDays($nights);
        $ready = [];
        $result = [];
        foreach ($this->offers->forStay($property, $arrival, $departure, $adults, $ages, $nationality) as $offer) {
            $type = $offer->roomType;
            $price = $offer->price?->onlineTotal;
            if ($price === null || ! ($ready[$type->id] ??= $this->availability->hasReadyRoom($type, $arrival, $departure))) {
                continue;
            }
            $result[] = ['roomTypeId' => $type->id, 'ratePlanId' => $offer->ratePlan->id,
                'name' => $type->name, 'total' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()];
        }

        return $result;
    }

    public function hold(Property $property, int $id): ?BookingHold
    {
        return BookingHold::query()->where('property_id', $property->id)->whereNull('booking_client_id')->whereKey($id)
            ->whereIn('id', DB::table('walk_in_holds')->where('property_id', $property->id)->select('booking_hold_id'))->first();
    }
}
