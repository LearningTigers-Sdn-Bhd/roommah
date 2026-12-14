<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Enums\Channels\AriChangeKind;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelProperty;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelAriChange>
 */
final class ChannelAriChangeFactory extends Factory
{
    protected $model = ChannelAriChange::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_property_id' => ChannelProperty::factory(),
            'room_type_id' => RoomType::factory(),
            'rate_plan_id' => null,
            'kind' => AriChangeKind::Availability,
            'date_from' => now()->addDay()->toDateString(),
            'date_to' => now()->addDays(3)->toDateString(),
            'sent_at' => null,
            'task_id' => null,
            'attempts' => 0,
            'last_error' => null,
        ];
    }
}
