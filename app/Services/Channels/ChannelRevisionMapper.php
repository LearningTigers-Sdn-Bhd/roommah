<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Reservations\NewUnitData;
use App\Enums\Rooms\SellUnit;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\OtaChannel;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Stateless mapper reading Channex booking revision payloads into Roommah units, payment amounts,
 * OTA channel records, and sanitized guest details using exact BigDecimal money math.
 */
final class ChannelRevisionMapper
{
    public function __construct(
        private ChannelUnmappedRates $unmappedRates,
        private ChannelGuestSanitizer $guestSanitizer,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return list<NewUnitData>
     *
     * @throws ChannelRevisionRefused
     */
    public function units(ChannelProperty $channelProperty, array $payload, string $channelName): array
    {
        $fallbacks = $this->unmappedRates->mappings($channelProperty, $payload);
        $rooms = $this->split($channelProperty, $payload, $fallbacks);

        if ($rooms === []) {
            throw new ChannelRevisionRefused(__('The booking has no rooms.'));
        }

        $roomTypeIds = $channelProperty->roomTypeMappings()->pluck('room_type_id', 'external_room_type_id');
        $mappings = ChannelRatePlanMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->whereIn('external_rate_plan_id', array_values(array_filter(array_column($rooms, 'rate_plan_id'))))
            ->with('roomType')
            ->get()
            ->keyBy('external_rate_plan_id');

        return array_map(function (array $room, int $index) use ($mappings, $roomTypeIds, $fallbacks, $channelName): NewUnitData {
            if (empty($room['room_type_id'])) {
                throw new ChannelRevisionRefused(__('Room :number is not mapped to a room type on the channel.', ['number' => $index + 1]));
            }

            $mapping = empty($room['rate_plan_id'])
                ? ($fallbacks[(string) $room['room_type_id']] ?? null)
                : $mappings->get((string) $room['rate_plan_id']);

            if ($mapping === null) {
                $message = empty($room['rate_plan_id'])
                    ? __('Room :number arrived on an unmapped OTA rate and no valid fallback rate plan is configured on this connection.', ['number' => $index + 1])
                    : __('Room :number is not mapped to a rate plan.', ['number' => $index + 1]);

                throw new ChannelRevisionRefused($message);
            }

            $arrival = $this->parseDate($room['checkin_date'] ?? null);
            $departure = $this->parseDate($room['checkout_date'] ?? null);

            if ($arrival === null || $departure === null || $departure->lte($arrival)) {
                throw new ChannelRevisionRefused(__('Room :number has invalid stay dates.', ['number' => $index + 1]));
            }

            $occupancy = is_array($room['occupancy'] ?? null) ? $room['occupancy'] : [];
            $children = max(0, (int) ($occupancy['children'] ?? 0));
            $infants = max(0, (int) ($occupancy['infants'] ?? 0));
            $ages = array_values(array_map('intval', is_array($occupancy['ages'] ?? null) ? $occupancy['ages'] : []));
            $childAges = [...(count($ages) === $children ? $ages : array_fill(0, $children, 5)), ...array_fill(0, $infants, 0)];
            if ($roomTypeIds->get((string) $room['room_type_id']) !== $mapping->room_type_id) {
                throw new ChannelRevisionRefused(__('Room :number does not match the mapped rate plan.', ['number' => $index + 1]));
            }

            $isBed = $mapping->roomType->sell_unit === SellUnit::Bed;

            return new NewUnitData(
                roomTypeId: $mapping->room_type_id,
                ratePlanId: $mapping->rate_plan_id,
                arrivalDate: $arrival,
                departureDate: $departure,
                adults: $isBed ? 1 : max(1, (int) ($occupancy['adults'] ?? 1)),
                childAges: $isBed ? [] : $childAges,
                overrideTotal: $this->money($room['amount'] ?? null),
                overrideReason: __('Booked on :channel', ['channel' => $channelName]),
            );
        }, $rooms, array_keys($rooms));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function rooms(ChannelProperty $channelProperty, array $payload): array
    {
        return $this->split($channelProperty, $payload, $this->unmappedRates->mappings($channelProperty, $payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{amount: string, roomAmounts: list<string|null>, reference: string|null}|null
     */
    public function otaPayment(array $payload, ?ChannelProperty $channelProperty = null): ?array
    {
        if (($payload['payment_collect'] ?? null) !== 'ota') {
            return null;
        }

        $amount = $this->money($payload['amount'] ?? null);

        if ($amount === null || ! BigDecimal::of($amount)->isPositive()) {
            return null;
        }

        $rooms = $channelProperty === null
            ? (is_array($payload['rooms'] ?? null) ? array_values($payload['rooms']) : [])
            : $this->rooms($channelProperty, $payload);

        return [
            'amount' => $amount,
            'roomAmounts' => array_map(fn (mixed $room): ?string => is_array($room) ? $this->money($room['amount'] ?? null) : null, $rooms),
            'reference' => $this->otaPaymentReference($payload),
        ];
    }

    public function channel(string $otaName): OtaChannel
    {
        return OtaChannel::forName($otaName);
    }

    public function channelName(OtaChannel $channel, string $otaName): string
    {
        return $channel->is_other ? (trim($otaName) !== '' ? trim($otaName) : 'OTA') : $channel->name;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{full_name: string, email: string|null, phone: string|null, country_code: string|null}
     */
    public function guest(array $payload): array
    {
        return $this->guestSanitizer->guest($payload);
    }

    public function money(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        return BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp)->__toString();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, ChannelRatePlanMapping>  $fallbacks
     * @return list<array<string, mixed>>
     */
    private function split(ChannelProperty $channelProperty, array $payload, array $fallbacks): array
    {
        $rooms = is_array($payload['rooms'] ?? null) ? array_values(array_filter($payload['rooms'], is_array(...))) : [];
        $bedPlans = ChannelRatePlanMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->whereIn('external_rate_plan_id', array_values(array_filter(array_column($rooms, 'rate_plan_id'))))
            ->whereHas('roomType', static fn ($query) => $query->where('sell_unit', SellUnit::Bed->value))
            ->pluck('external_rate_plan_id')
            ->all();

        $split = [];

        foreach ($rooms as $room) {
            $occupancy = is_array($room['occupancy'] ?? null) ? $room['occupancy'] : [];
            $beds = max(1, (int) ($occupancy['adults'] ?? 1) + (int) ($occupancy['children'] ?? 0));

            if ($beds === 1 || ! $this->isBed($room, $bedPlans, $fallbacks)) {
                $split[] = $room;

                continue;
            }

            $guests = is_array($room['guests'] ?? null) ? array_values($room['guests']) : [];
            $amounts = $this->shares($room['amount'] ?? null, $beds);
            $days = [];

            foreach (is_array($room['days'] ?? null) ? $room['days'] : [] as $date => $price) {
                $days[$date] = $this->shares($price, $beds);
            }

            for ($bed = 0; $bed < $beds; $bed++) {
                $split[] = [
                    ...$room,
                    'occupancy' => ['adults' => 1, 'children' => 0, 'infants' => 0, 'ages' => []],
                    'guests' => isset($guests[$bed]) ? [$guests[$bed]] : [],
                    'amount' => $amounts === null ? ($room['amount'] ?? null) : $amounts[$bed],
                    'days' => array_map(static fn (?array $shares): mixed => $shares[$bed] ?? null, $days),
                ];
            }
        }

        return $split;
    }

    /**
     * @param  array<string, mixed>  $room
     * @param  array<mixed>  $bedPlans
     * @param  array<string, ChannelRatePlanMapping>  $fallbacks
     */
    private function isBed(array $room, array $bedPlans, array $fallbacks): bool
    {
        if (! empty($room['rate_plan_id'])) {
            return in_array($room['rate_plan_id'], $bedPlans, true);
        }

        return ($fallbacks[(string) ($room['room_type_id'] ?? '')] ?? null)?->roomType->sell_unit === SellUnit::Bed;
    }

    /**
     * Splits a numeric amount evenly into $parts decimal strings with exact remainder cents on first parts.
     *
     * @return list<string>|null
     */
    private function shares(mixed $amount, int $parts): ?array
    {
        if (! is_numeric($amount)) {
            return null;
        }

        $cents = BigDecimal::of((string) $amount)
            ->multipliedBy(100)
            ->toScale(0, RoundingMode::HalfUp)
            ->toBigInteger()
            ->toInt();
        $base = intdiv($cents, $parts);
        $extra = $cents - ($base * $parts);

        return array_map(
            static fn (int $part): string => BigDecimal::ofUnscaledValue($base + ($part < $extra ? 1 : 0), 2)->__toString(),
            range(0, $parts - 1),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function otaPaymentReference(array $payload): ?string
    {
        $guarantee = is_array($payload['guarantee'] ?? null) ? $payload['guarantee'] : [];

        if (($guarantee['is_virtual'] ?? false) === true) {
            $date = $this->parseDate($guarantee['meta']['virtual_card_effective_date'] ?? null)?->toDateString();

            return $date === null ? __('Virtual card') : __('Virtual card · charge from :date', ['date' => $date]);
        }

        if (($payload['payment_type'] ?? null) === 'bank_transfer') {
            return __('Bank transfer');
        }

        return null;
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}
