<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;

/**
 * Resolves fallback Roommah rate plans for OTA rooms that arrive with a Channex room_type_id
 * and no Channex rate_plan_id (e.g. Dynamic Rates on Agoda).
 */
final class ChannelUnmappedRates
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, ChannelRatePlanMapping>
     */
    public function mappings(ChannelProperty $channelProperty, array $payload): array
    {
        $roomTypes = array_values(array_unique(array_map(
            static fn (array $room): string => (string) $room['room_type_id'],
            $this->unmappedRooms($payload),
        )));

        if ($roomTypes === [] || blank($payload['channel_id'] ?? null)) {
            return [];
        }

        $ratePlanId = ChannelConnection::query()
            ->where('channel_property_id', $channelProperty->id)
            ->where('external_channel_id', (string) $payload['channel_id'])
            ->value('unmapped_rate_plan_id');

        if ($ratePlanId === null) {
            return [];
        }

        $plans = ChannelRatePlanMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->where('rate_plan_id', $ratePlanId)
            ->with(['roomType', 'ratePlan'])
            ->get()
            ->keyBy('room_type_id');

        if ($plans->isEmpty()) {
            return [];
        }

        return ChannelRoomTypeMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->whereIn('external_room_type_id', $roomTypes)
            ->whereIn('room_type_id', $plans->keys())
            ->pluck('room_type_id', 'external_room_type_id')
            ->map(static fn (int $roomTypeId): ChannelRatePlanMapping => $plans->get($roomTypeId))
            ->all();
    }

    /**
     * Staff note explaining when an unmapped OTA rate was accepted under the fallback plan at the OTA price.
     *
     * @param  array<string, mixed>  $payload
     */
    public function note(ChannelProperty $channelProperty, array $payload, string $channelName): ?string
    {
        $mappings = $this->mappings($channelProperty, $payload);
        $saved = array_values(array_filter(
            $this->unmappedRooms($payload),
            static fn (array $room): bool => isset($mappings[(string) $room['room_type_id']]),
        ));

        if ($saved === []) {
            return null;
        }

        $plan = $mappings[(string) $saved[0]['room_type_id']]->ratePlan->name;
        $codes = array_values(array_unique(array_filter(array_map(
            static fn (array $room): string => (string) ($room['meta']['rate_plan_code'] ?? ''),
            $saved,
        ))));

        return $codes === []
            ? __('A :channel rate is not mapped on the Channel Manager. Saved on :plan at the :channel price.', ['channel' => $channelName, 'plan' => $plan])
            : __(':channel rate :codes is not mapped on the Channel Manager. Saved on :plan at the :channel price.', ['channel' => $channelName, 'codes' => implode(', ', $codes), 'plan' => $plan]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function unmappedRooms(array $payload): array
    {
        $rooms = is_array($payload['rooms'] ?? null) ? array_filter($payload['rooms'], is_array(...)) : [];

        return array_values(array_filter(
            $rooms,
            static fn (array $room): bool => empty($room['rate_plan_id']) && ! empty($room['room_type_id']),
        ));
    }
}
