<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Actions\BookingEngine\CreateBookingHold;
use App\Data\BookingEngine\NewBookingHoldData;
use App\Enums\Reservations\BookingSourceType;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\RoomType;
use App\Services\SelfCheckIn\WalkInAvailability;
use Illuminate\Support\Facades\DB;

final class CreateWalkInHold
{
    public function __construct(private CreateBookingHold $create, private WalkInAvailability $availability) {}

    public function __invoke(Property $property, NewBookingHoldData $data): BookingHold
    {
        return DB::transaction(function () use ($property, $data): BookingHold {
            $type = RoomType::query()->where('property_id', $property->id)->active()->lockForUpdate()->findOrFail($data->lines[0]->roomTypeId);
            if (! $this->availability->day($property)->isSameDay($data->arrival)
                || ! $this->availability->hasReadyRoom($type, $data->arrival, $data->departure)) {
                throw ActionRefused::because(__('No ready room is available. Search again or contact the front desk.'), 'not_available', 409);
            }
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();
            if (BookingHold::query()->where('property_id', $property->id)->whereNull('booking_client_id')->open()->count() >= 10) {
                throw ActionRefused::because(__('Too many bookings in progress. Try again shortly.'), 'hold_limit_reached', 409);
            }

            $result = ($this->create)(null, $property, $data);
            if ($result->hold === null) {
                throw ActionRefused::because($result->message ?? __('Search again for an available room.'), $result->refusal ?? 'not_available', 409);
            }
            $this->ensureSource($property);
            DB::table('walk_in_holds')->insert(['property_id' => $property->id, 'booking_hold_id' => $result->hold->id, 'created_at' => now(), 'updated_at' => now()]);

            return $result->hold;
        });
    }

    private function ensureSource(Property $property): void
    {
        if (! BookingSource::query()->where('property_id', $property->id)->where('type', BookingSourceType::WalkIn)->where('is_system', true)->exists()) {
            $source = new BookingSource(['name' => 'Walk-in', 'type' => BookingSourceType::WalkIn, 'is_active' => true, 'sort_order' => BookingSourceType::WalkIn->listOrder(), 'badge_letters' => 'WI', 'badge_color' => 'blue']);
            $source->forceFill(['property_id' => $property->id, 'is_system' => true])->save();
        }
    }
}
