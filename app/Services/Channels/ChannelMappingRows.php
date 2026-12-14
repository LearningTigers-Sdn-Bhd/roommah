<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\ChannelMapRowData;
use App\Data\Channels\ChannelRatePlanOptionData;
use App\Enums\Channels\ChannelSellMode;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelOtaMapping;
use App\Models\Channels\ChannelRatePlanMapping;

/**
 * The lines of the map page: one per room, rate and guest count the OTA lists, with the saved plan or, where there is
 * none, a plan whose room and rate titles match. The admin confirms every line. It reads only.
 */
final class ChannelMappingRows
{
    public function __construct(private ChannelCapability $capability) {}

    /**
     * @param  list<array<string, mixed>>  $rooms
     * @return list<ChannelMapRowData>
     */
    public function forConnection(ChannelConnection $connection, array $rooms): array
    {
        $saved = $connection->otaMappings()->get();
        $hasSaved = $saved->isNotEmpty();
        $choices = $this->choices($connection);
        $taken = [];
        $rows = [];

        foreach ($rooms as $room) {
            foreach ($room['rates'] ?? [] as $rate) {
                $roomCode = (string) ($room['id'] ?? '');
                $rateCode = (string) ($rate['id'] ?? '');
                $occupancies = array_values(array_unique(array_map(intval(...), $rate['occupancies'] ?? [])));
                rsort($occupancies);

                foreach ($occupancies === [] ? [null] : $occupancies as $occupancy) {
                    $existing = $saved->first(static fn (ChannelOtaMapping $mapping): bool => (string) $mapping->ota_room_code === $roomCode
                        && (string) $mapping->ota_rate_code === $rateCode
                        && ($occupancy === null || $mapping->occupancy === $occupancy)
                        && ! isset($taken[$mapping->id]));

                    if ($existing !== null) {
                        $taken[$existing->id] = true;
                    }

                    $rows[] = [
                        'key' => "{$roomCode}|{$rateCode}|".($occupancy ?? 'any'),
                        'roomCode' => $roomCode,
                        'roomTitle' => (string) ($room['title'] ?? __('Room')),
                        'rateCode' => $rateCode,
                        'rateTitle' => (string) ($rate['title'] ?? __('Rate')),
                        'occupancy' => $occupancy,
                        'ratePlanMappingId' => $existing !== null
                            ? (string) $existing->channel_rate_plan_mapping_id
                            : ($hasSaved ? null : $this->suggest($choices, $room['title'] ?? '', $rate['title'] ?? '', $occupancy)),
                        'isPrimary' => $existing !== null && (bool) $existing->is_primary,
                        'rateType' => $existing?->rate_type,
                    ];
                }
            }
        }

        return $this->withPrimaries($rows);
    }

    /**
     * Every plan occupancy an OTA line can take.
     *
     * @return list<ChannelRatePlanOptionData>
     */
    public function options(ChannelConnection $connection): array
    {
        return array_map(
            static fn (array $choice): ChannelRatePlanOptionData => new ChannelRatePlanOptionData(
                $choice['value'],
                $choice['roomTypeId'],
                $choice['roomType'],
                $choice['ratePlan'],
                $choice['perRoom'],
                $choice['occupancies'],
            ),
            $this->choices($connection),
        );
    }

    /**
     * @return list<array{value: string, roomTypeId: int, perRoom: bool, occupancies: list<int>, roomType: string, ratePlan: string}>
     */
    private function choices(ChannelConnection $connection): array
    {
        $mappings = $connection->channelProperty->ratePlanMappings()
            ->with(['ratePlan', 'roomType'])
            ->get()
            ->sortBy(static fn (ChannelRatePlanMapping $mapping): string => sprintf('%06d-%s', $mapping->roomType->position, $mapping->ratePlan->name));
        $choices = [];

        foreach ($mappings as $mapping) {
            $choices[] = [
                'value' => (string) $mapping->id,
                'roomTypeId' => $mapping->room_type_id,
                'perRoom' => $mapping->sell_mode === ChannelSellMode::PerRoom,
                'occupancies' => $mapping->sell_mode->occupancies($this->capability->channelAdults($mapping->roomType)),
                'roomType' => $mapping->roomType->name,
                'ratePlan' => $mapping->ratePlan->name,
            ];
        }

        return $choices;
    }

    /**
     * The plan whose room type and name equal the OTA room and rate titles, if it can take the line's guest count.
     *
     * @param  list<array{value: string, roomTypeId: int, perRoom: bool, occupancies: list<int>, roomType: string, ratePlan: string}>  $choices
     */
    private function suggest(array $choices, string $roomTitle, string $rateTitle, ?int $occupancy): ?string
    {
        foreach ($choices as $choice) {
            $fits = $occupancy === null || $choice['perRoom'] || in_array($occupancy, $choice['occupancies'], true);

            if ($fits
                && $this->normalize($choice['roomType']) === $this->normalize($roomTitle)
                && $this->normalize($choice['ratePlan']) === $this->normalize($rateTitle)) {
                return $choice['value'];
            }
        }

        return null;
    }

    /**
     * An OTA room and rate with mapped lines and no primary among them makes its highest occupancy primary, because
     * Channex needs exactly one primary mapping for each. The lines are highest-first.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<ChannelMapRowData>
     */
    private function withPrimaries(array $rows): array
    {
        $primaryOf = [];

        foreach ($rows as $row) {
            if ($row['ratePlanMappingId'] !== null && $row['isPrimary']) {
                $primaryOf["{$row['roomCode']}|{$row['rateCode']}"] = true;
            }
        }

        foreach ($rows as $index => $row) {
            $group = "{$row['roomCode']}|{$row['rateCode']}";

            if ($row['ratePlanMappingId'] !== null && ! isset($primaryOf[$group])) {
                $primaryOf[$group] = true;
                $rows[$index]['isPrimary'] = true;
            }
        }

        return array_map(static fn (array $row): ChannelMapRowData => new ChannelMapRowData(
            key: $row['key'],
            roomCode: $row['roomCode'],
            roomTitle: $row['roomTitle'],
            rateCode: $row['rateCode'],
            rateTitle: $row['rateTitle'],
            occupancy: $row['occupancy'],
            ratePlanMappingId: $row['ratePlanMappingId'],
            isPrimary: $row['isPrimary'],
            rateType: $row['rateType'],
        ), $rows);
    }

    private function normalize(string $text): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', $text));
    }
}
