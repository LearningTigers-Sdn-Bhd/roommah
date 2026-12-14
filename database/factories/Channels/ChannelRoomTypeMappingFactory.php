<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelRoomTypeMapping>
 */
final class ChannelRoomTypeMappingFactory extends Factory
{
    protected $model = ChannelRoomTypeMapping::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'room_type_id' => RoomType::factory(),
            'external_room_type_id' => fake()->unique()->uuid(),
        ];
    }
}
