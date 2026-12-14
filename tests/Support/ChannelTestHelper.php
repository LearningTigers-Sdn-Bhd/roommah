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
use ArrayObject;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\Queue;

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
        ChannelRoomTypeMapping::query()->firstOrCreate(
            [
                'channel_property_id' => $channelProperty->id,
                'room_type_id' => $roomType->id,
            ],
            [
                'external_room_type_id' => 'rt-'.$roomType->id,
            ],
        );

        return ChannelRatePlanMapping::factory()->create([
            'channel_property_id' => $channelProperty->id,
            'room_type_id' => $roomType->id,
            'rate_plan_id' => $ratePlan->id,
            'external_rate_plan_id' => 'rp-'.$roomType->id.'-'.$ratePlan->id,
        ]);
    }

    /**
     * Replaces the default queue with a recording Queue subclass that runs real `afterCommit` filtering.
     *
     * @return ArrayObject<int, string>
     */
    public static function recordQueuedJobs(): ArrayObject
    {
        /** @var ArrayObject<int, string> $pushed */
        $pushed = new ArrayObject;
        $queue = new class($pushed) extends Queue implements QueueContract
        {
            /** @param  ArrayObject<int, string>  $pushed */
            public function __construct(private ArrayObject $pushed) {}

            public function size($queue = null): int
            {
                return count($this->pushed);
            }

            public function pendingSize($queue = null): int
            {
                return count($this->pushed);
            }

            public function delayedSize($queue = null): int
            {
                return 0;
            }

            public function reservedSize($queue = null): int
            {
                return 0;
            }

            public function creationTimeOfOldestPendingJob($queue = null): ?int
            {
                return null;
            }

            public function push($job, $data = '', $queue = null)
            {
                return $this->later(0, $job, $data, $queue);
            }

            public function pushRaw($payload, $queue = null, array $options = []) {}

            public function later($delay, $job, $data = '', $queue = null)
            {
                return $this->enqueueUsing($job, $this->createPayload($job, $queue, $data), $queue, $delay, function () use ($job): int {
                    $this->pushed[] = is_object($job) ? $job::class : (string) $job;

                    return count($this->pushed);
                });
            }

            public function pop($queue = null) {}
        };

        app('queue')->addConnector('recording', static fn (): ConnectorInterface => new class($queue) implements ConnectorInterface
        {
            public function __construct(private QueueContract $queue) {}

            public function connect(array $config): QueueContract
            {
                return $this->queue;
            }
        });

        config(['queue.connections.recording' => ['driver' => 'recording'], 'queue.default' => 'recording']);

        return $pushed;
    }
}
