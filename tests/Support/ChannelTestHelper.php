<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;

/**
 * Builds a property with one sellable room type and a rate plan, and the channel mappings a sync would save.
 */
final class ChannelTestHelper
{
    /**
     * @return array{0: Property, 1: RoomType, 2: RatePlan}
     */
    public static function sellableProperty(): array
    {
        $property = PropertyTestHelper::createProperty();
        $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe', 'max_adults' => 2, 'base_occupancy' => 2]);
        Room::factory()->for($property)->for($roomType)->create(['number' => '101']);
        $plan = RatePlan::factory()->for($property)->create(['name' => 'Basic']);
        $plan->roomTypes()->attach($roomType);

        return [$property, $roomType, $plan];
    }

    public static function synced(Property $property): ChannelProperty
    {
        return ChannelProperty::factory()->create(['property_id' => $property->id]);
    }

    public static function mapPair(ChannelProperty $channelProperty, RoomType $roomType, RatePlan $ratePlan): ChannelRatePlanMapping
    {
        ChannelRoomTypeMapping::factory()->create([
            'channel_property_id' => $channelProperty->id,
            'room_type_id' => $roomType->id,
            'external_room_type_id' => 'rt-'.$roomType->id,
        ]);

        return ChannelRatePlanMapping::factory()->create([
            'channel_property_id' => $channelProperty->id,
            'room_type_id' => $roomType->id,
            'rate_plan_id' => $ratePlan->id,
            'external_rate_plan_id' => 'rp-'.$roomType->id.'-'.$ratePlan->id,
        ]);
    }
}
