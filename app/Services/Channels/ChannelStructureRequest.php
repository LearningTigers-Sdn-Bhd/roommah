<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\ChannelSellMode;
use App\Integrations\Channex\ChannexStructureMapper;
use App\Models\Channels\ChannelProperty;
use App\Models\Property\Property;

/**
 * Builds the structure body the driver sends: the property, its room types, and each room type's rate plans. The
 * external ids from the saved mappings make a second sync an update instead of a duplicate.
 */
final class ChannelStructureRequest
{
    public function __construct(
        private ChannexStructureMapper $mapper,
        private ChannelCapability $capability,
    ) {}

    /**
     * @return array{property: array{external_id: string|null, payload: array<string, mixed>}, room_types: array<int, array{external_id: string|null, payload: array<string, mixed>, rate_plans: array<int, array{external_id: string|null, payload: array<string, mixed>}>}>}
     */
    public function forProperty(Property $property, ChannelStructure $structure, ?ChannelProperty $channelProperty): array
    {
        $roomTypeIds = $channelProperty === null ? [] : $channelProperty->roomTypeMappings->pluck('external_room_type_id', 'room_type_id')->all();
        $ratePlanIds = [];

        foreach ($channelProperty->ratePlanMappings ?? [] as $mapping) {
            $ratePlanIds["{$mapping->room_type_id}:{$mapping->rate_plan_id}"] = $mapping->external_rate_plan_id;
        }

        $currency = (string) ($property->settings->currency ?? 'MYR');
        $roomTypes = [];

        foreach ($structure->sent()->groupBy(static fn (ChannelStructurePair $pair): int => $pair->roomType->id) as $roomTypeId => $pairs) {
            $roomType = $pairs->first()->roomType;
            $ratePlans = [];

            foreach ($pairs as $pair) {
                $ratePlans[$pair->ratePlan->id] = [
                    'external_id' => $ratePlanIds["{$roomTypeId}:{$pair->ratePlan->id}"] ?? null,
                    'payload' => $this->mapper->ratePlan($pair->ratePlan, $roomType, $currency),
                ];
            }

            $roomTypes[$roomTypeId] = [
                'external_id' => $roomTypeIds[$roomTypeId] ?? null,
                'payload' => $this->mapper->roomType($roomType, $this->capability->activeRoomCount($roomType)),
                'rate_plans' => $ratePlans,
            ];
        }

        return [
            'property' => ['external_id' => $channelProperty?->external_property_id, 'payload' => $this->mapper->property($property)],
            'room_types' => $roomTypes,
        ];
    }

    /**
     * How each sent pair is sold, by "room type id:rate plan id". The ARI values follow what was sent.
     *
     * @return array<string, ChannelSellMode>
     */
    public function sellModes(ChannelStructure $structure): array
    {
        $modes = [];

        foreach ($structure->sent() as $pair) {
            $modes["{$pair->roomType->id}:{$pair->ratePlan->id}"] = $this->capability->sellMode($pair->ratePlan, $pair->roomType);
        }

        return $modes;
    }
}
