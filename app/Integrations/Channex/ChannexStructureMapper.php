<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

use App\Enums\Channels\ChannelSellMode;
use App\Enums\Property\PropertyType;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Channels\ChannelCapability;
use Illuminate\Support\Str;

/**
 * Builds the Channex property, room type and rate plan bodies. Ids that Channex owns (property_id, room_type_id) are
 * added by the structure client once they are known. Every plan is sent as an independent manual plan: Roommah works
 * out each price and sends it with the rates.
 */
final class ChannexStructureMapper
{
    public function __construct(private ChannelCapability $capability) {}

    /**
     * @return array<string, mixed>
     */
    public function property(Property $property): array
    {
        $settings = $property->settings;

        return array_filter([
            'title' => $property->name,
            'currency' => $settings->currency,
            'timezone' => $settings->time_zone,
            'property_type' => $this->propertyType($property->type),
            'country' => $property->country_code,
            'state' => $property->state_code,
            'city' => $property->city,
            'address' => $this->address($property),
            'zip_code' => $property->postal_code,
            'email' => $property->contact_email,
            'phone' => $property->contact_phone === null ? null : Str::limit($property->contact_phone, 32, ''),
            'group_id' => config('services.channex.group_id'),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * @return array<string, mixed>
     */
    public function roomType(RoomType $roomType, int $activeUnits): array
    {
        return [
            'title' => Str::limit($roomType->name, 255, ''),
            'count_of_rooms' => $activeUnits,
            'occ_adults' => $this->capability->channelAdults($roomType),
            'occ_children' => $this->capability->channelChildren($roomType),
            'occ_infants' => 0,
            'default_occupancy' => min($roomType->base_occupancy, $this->capability->channelAdults($roomType)),
            'room_kind' => $this->capability->roomKind($roomType),
            'content' => ['description' => $roomType->description],
        ];
    }

    /**
     * A Channex rate plan title is unique per property, so it joins the plan and the room type.
     */
    public function ratePlanTitle(RatePlan $ratePlan, RoomType $roomType): string
    {
        return Str::limit("{$ratePlan->name} · {$roomType->name}", 255, '');
    }

    /**
     * @return array<string, mixed>
     */
    public function ratePlan(RatePlan $ratePlan, RoomType $roomType, string $currency): array
    {
        $sellMode = $this->capability->sellMode($ratePlan, $roomType);

        return [
            'title' => $this->ratePlanTitle($ratePlan, $roomType),
            'currency' => $currency,
            'sell_mode' => $sellMode->value,
            'rate_mode' => 'manual',
            'options' => $this->options($roomType, $sellMode),
            'children_fee' => $this->capability->childFee($ratePlan),
            'infant_fee' => '0.00',
            'min_stay_arrival' => array_fill(0, 7, 1),
            'min_stay_through' => array_fill(0, 7, 1),
            'max_stay' => array_fill(0, 7, 0),
            'closed_to_arrival' => array_fill(0, 7, false),
            'closed_to_departure' => array_fill(0, 7, false),
            'stop_sell' => array_fill(0, 7, false),
        ];
    }

    /**
     * Per room: one option at the top occupancy. Per person: one option for each adult count, the top one primary.
     * Prices come with the ARI sync, so each option starts at 0.
     *
     * @return list<array{occupancy: int, is_primary: bool, rate: int}>
     */
    private function options(RoomType $roomType, ChannelSellMode $sellMode): array
    {
        return array_map(
            fn (int $occupancy): array => [
                'occupancy' => $occupancy,
                'is_primary' => $occupancy === $this->capability->channelAdults($roomType),
                'rate' => 0,
            ],
            $sellMode->occupancies($this->capability->channelAdults($roomType)),
        );
    }

    private function propertyType(?PropertyType $type): ?string
    {
        return match ($type) {
            PropertyType::Hotel => 'hotel',
            PropertyType::Hostel => 'hostel',
            PropertyType::Resort => 'resort',
            PropertyType::ServicedApartment => 'apart_hotel',
            PropertyType::Homestay => 'guest_house',
            null => null,
        };
    }

    private function address(Property $property): ?string
    {
        $address = trim(implode(', ', array_filter([$property->address_line1, $property->address_line2])));

        return $address === '' ? null : Str::limit($address, 255, '');
    }
}
