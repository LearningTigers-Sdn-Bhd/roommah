<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\AriChangeKind;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds compressed `/restrictions` and `/availability` value lists from waiting outbox rows, computing live prices,
 * restrictions and availability at send time.
 */
final class ChannelAriPayloadBuilder
{
    public function __construct(
        private ChannelAriValues $values,
        private ChannelAriRanges $ranges,
        private ChannelAriWindow $window,
    ) {}

    /**
     * Claim waiting rows for one flush batch inside a short transaction so concurrent writers cannot merge into them.
     *
     * @return Collection<int, ChannelAriChange>
     */
    public function claimBatch(ChannelProperty $channelProperty, bool $full, string $batchToken, int $claimTtlMinutes): Collection
    {
        return DB::transaction(function () use ($channelProperty, $full, $batchToken, $claimTtlMinutes): Collection {
            if ($full) {
                $this->addFullRange($channelProperty);
            }

            $staleClaim = now()->subMinutes($claimTtlMinutes);
            $changes = ChannelAriChange::query()
                ->where('channel_property_id', $channelProperty->id)
                ->waiting()
                ->when(! $full, static fn ($query) => $query->whereNull('last_error'))
                ->where(static fn ($query) => $query
                    ->whereNull('batch_token')
                    ->orWhere('claimed_at', '<', $staleClaim))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($changes->isNotEmpty()) {
                ChannelAriChange::query()
                    ->whereKey($changes->pluck('id')->all())
                    ->update(['batch_token' => $batchToken, 'claimed_at' => now()]);
            }

            return $changes;
        });
    }

    private function addFullRange(ChannelProperty $channelProperty): void
    {
        [$first, $last] = $this->window->forProperty($channelProperty->property);
        $rows = [];

        foreach (ChannelRoomTypeMapping::query()->where('channel_property_id', $channelProperty->id)->pluck('room_type_id') as $roomTypeId) {
            $rows[] = [(int) $roomTypeId, null, AriChangeKind::Availability];
        }

        foreach (ChannelRatePlanMapping::query()->where('channel_property_id', $channelProperty->id)->get(['room_type_id', 'rate_plan_id']) as $mapping) {
            $rows[] = [$mapping->room_type_id, $mapping->rate_plan_id, AriChangeKind::Rates];
        }

        foreach ($rows as [$roomTypeId, $ratePlanId, $kind]) {
            $waiting = ChannelAriChange::query()
                ->where('channel_property_id', $channelProperty->id)
                ->where('room_type_id', $roomTypeId)
                ->when(
                    $ratePlanId === null,
                    static fn ($query) => $query->whereNull('rate_plan_id'),
                    static fn ($query) => $query->where('rate_plan_id', $ratePlanId),
                )
                ->where('kind', $kind)
                ->waiting()
                ->whereNull('batch_token')
                ->oldest('id')
                ->lockForUpdate()
                ->first();

            if ($waiting === null) {
                ChannelAriChange::query()->create([
                    'channel_property_id' => $channelProperty->id,
                    'room_type_id' => $roomTypeId,
                    'rate_plan_id' => $ratePlanId,
                    'kind' => $kind,
                    'date_from' => $first->toDateString(),
                    'date_to' => $last->toDateString(),
                ]);

                continue;
            }

            $waiting->update([
                'date_from' => min($waiting->date_from, $first)->toDateString(),
                'date_to' => max($waiting->date_to, $last)->toDateString(),
                'last_error' => null,
            ]);
        }
    }

    /**
     * @param  Collection<int, ChannelAriChange>  $changes
     * @return list<array<string, mixed>>
     */
    public function restrictions(
        ChannelProperty $channelProperty,
        Collection $changes,
        string $currency,
        CarbonImmutable $first,
        CarbonImmutable $last,
    ): array {
        $mappings = ChannelRatePlanMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->get()
            ->keyBy(static fn (ChannelRatePlanMapping $mapping): string => "{$mapping->room_type_id}:{$mapping->rate_plan_id}");
        $roomTypes = RoomType::query()
            ->where('property_id', $channelProperty->property_id)
            ->whereKey($changes->pluck('room_type_id')->unique()->all())
            ->active()
            ->get()
            ->keyBy('id');
        $plans = RatePlan::query()
            ->where('property_id', $channelProperty->property_id)
            ->whereKey($changes->pluck('rate_plan_id')->unique()->filter()->all())
            ->active()
            ->get()
            ->keyBy('id');
        $values = [];

        foreach ($changes->groupBy(static fn (ChannelAriChange $change): string => "{$change->room_type_id}:{$change->rate_plan_id}") as $key => $group) {
            $mapping = $mappings->get($key);
            $roomType = $roomTypes->get($group->first()->room_type_id);
            $plan = $plans->get($group->first()->rate_plan_id);

            if ($mapping === null || $roomType === null || $plan === null) {
                continue;
            }

            $dates = [];

            foreach ($this->mergedRanges($group, $first, $last) as [$from, $to]) {
                $dates += $this->values->restrictions(
                    $plan,
                    $roomType,
                    CarbonImmutable::parse($from),
                    CarbonImmutable::parse($to),
                    $currency,
                    $mapping->sell_mode,
                );
            }

            foreach ($this->ranges->compress($dates) as $range) {
                $values[] = [
                    'property_id' => $channelProperty->external_property_id,
                    'rate_plan_id' => $mapping->external_rate_plan_id,
                    'date_from' => $range['from'],
                    'date_to' => $range['to'],
                    ...$range['values'],
                ];
            }
        }

        return $values;
    }

    /**
     * @param  Collection<int, ChannelAriChange>  $changes
     * @return list<array<string, mixed>>
     */
    public function availability(
        ChannelProperty $channelProperty,
        Collection $changes,
        CarbonImmutable $first,
        CarbonImmutable $last,
    ): array {
        $mappings = ChannelRoomTypeMapping::query()
            ->where('channel_property_id', $channelProperty->id)
            ->get()
            ->keyBy('room_type_id');
        $roomTypes = RoomType::query()
            ->where('property_id', $channelProperty->property_id)
            ->whereKey($changes->pluck('room_type_id')->unique()->all())
            ->active()
            ->get()
            ->keyBy('id');
        $values = [];

        foreach ($changes->groupBy('room_type_id') as $roomTypeId => $group) {
            $mapping = $mappings->get($roomTypeId);
            $roomType = $roomTypes->get($roomTypeId);

            if ($mapping === null || $roomType === null) {
                continue;
            }

            $dates = [];

            foreach ($this->mergedRanges($group, $first, $last) as [$from, $to]) {
                $dates += $this->values->availability([$roomType], CarbonImmutable::parse($from), CarbonImmutable::parse($to))[$roomTypeId] ?? [];
            }

            foreach ($this->ranges->compress($dates) as $range) {
                $values[] = [
                    'property_id' => $channelProperty->external_property_id,
                    'room_type_id' => $mapping->external_room_type_id,
                    'date_from' => $range['from'],
                    'date_to' => $range['to'],
                    'availability' => $range['values']['availability'],
                ];
            }
        }

        return $values;
    }

    /**
     * @param  Collection<int, ChannelAriChange>  $group
     * @return list<array{0: string, 1: string}>
     */
    private function mergedRanges(Collection $group, CarbonImmutable $first, CarbonImmutable $last): array
    {
        return $this->ranges->merge(
            $group->map(static fn (ChannelAriChange $change): array => [
                $change->date_from->max($first)->toDateString(),
                $change->date_to->min($last)->toDateString(),
            ])->all(),
        );
    }
}
