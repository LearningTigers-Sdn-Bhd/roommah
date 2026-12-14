<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\AriChangeKind;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Events\Availability\InventoryChanged;
use App\Events\Rates\RatesChanged;
use App\Events\Reservations\ReservationChanged;
use App\Events\Rooms\RoomInventoryChanged;
use App\Jobs\Channels\FlushChannelAriJob;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Services\Channels\ChannelAriRanges;
use App\Services\Channels\ChannelAriWindow;
use Carbon\CarbonImmutable;

/**
 * Records a changed date range in the ARI outbox inside the originating transaction so a rollback leaves no outbox
 * row, then schedules the delayed flush after commit. Never merges into a row already claimed by an in-flight batch.
 */
final class RecordChannelAriChange
{
    public function __construct(
        private ChannelAriWindow $window,
        private ChannelAriRanges $ranges,
    ) {}

    public function __invoke(RatesChanged|InventoryChanged|ReservationChanged|RoomInventoryChanged $event): void
    {
        $channelProperty = ChannelProperty::query()
            ->with('property.settings')
            ->where('property_id', $event->propertyId)
            ->sending()
            ->first();

        if ($channelProperty === null) {
            return;
        }

        [$dateFrom, $dateTo] = $event instanceof RatesChanged
            ? [$event->dateFrom, $event->dateTo]
            : [$event->firstNight, $event->lastNight];

        $range = $this->window->clamp($channelProperty->property, $dateFrom, $dateTo);

        if ($range === null) {
            return;
        }

        [$from, $to] = $range;
        $pairs = $this->pairs($channelProperty, $event);

        if ($pairs === []) {
            return;
        }

        foreach ($pairs as [$roomTypeId, $ratePlanId, $kind]) {
            $this->record($channelProperty, $roomTypeId, $ratePlanId, $kind, $from, $to);
        }

        if ($channelProperty->status === ChannelPropertyStatus::Synced) {
            FlushChannelAriJob::dispatch($channelProperty->id)
                ->delay(now()->addSeconds(random_int(10, 30)))
                ->afterCommit();
        }
    }

    /**
     * Every mapped room type and plan pair the event touches. Derived plans follow their parent's prices.
     *
     * @return list<array{0: int, 1: int|null, 2: AriChangeKind}>
     */
    private function pairs(
        ChannelProperty $channelProperty,
        RatesChanged|InventoryChanged|ReservationChanged|RoomInventoryChanged $event,
    ): array {
        if (! $event instanceof RatesChanged) {
            return array_values(ChannelRoomTypeMapping::query()
                ->where('channel_property_id', $channelProperty->id)
                ->when($event->roomTypeId !== null, static fn ($query) => $query->where('room_type_id', $event->roomTypeId))
                ->pluck('room_type_id')
                ->map(static fn (int $roomTypeId): array => [$roomTypeId, null, AriChangeKind::Availability])
                ->all());
        }

        return array_values(ChannelRatePlanMapping::query()
            ->with('ratePlan:id,parent_rate_plan_id')
            ->where('channel_property_id', $channelProperty->id)
            ->when($event->roomTypeId !== null, static fn ($query) => $query->where('room_type_id', $event->roomTypeId))
            ->get()
            ->filter(static fn (ChannelRatePlanMapping $mapping): bool => $event->ratePlanId === null
                || $mapping->rate_plan_id === $event->ratePlanId
                || $mapping->ratePlan->parent_rate_plan_id === $event->ratePlanId)
            ->map(static fn (ChannelRatePlanMapping $mapping): array => [$mapping->room_type_id, $mapping->rate_plan_id, AriChangeKind::Rates])
            ->all());
    }

    private function record(
        ChannelProperty $channelProperty,
        int $roomTypeId,
        ?int $ratePlanId,
        AriChangeKind $kind,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): void {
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
            ->whereNull('last_error')
            ->whereNull('batch_token')
            ->where('date_from', '<=', $to->addDay()->toDateString())
            ->where('date_to', '>=', $from->subDay()->toDateString())
            ->lockForUpdate()
            ->first();

        if ($waiting === null) {
            ChannelAriChange::query()->create([
                'channel_property_id' => $channelProperty->id,
                'room_type_id' => $roomTypeId,
                'rate_plan_id' => $ratePlanId,
                'kind' => $kind,
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
            ]);

            return;
        }

        [[$mergedFrom, $mergedTo]] = $this->ranges->merge([
            [$waiting->date_from->toDateString(), $waiting->date_to->toDateString()],
            [$from->toDateString(), $to->toDateString()],
        ]);

        $waiting->update([
            'date_from' => $mergedFrom,
            'date_to' => $mergedTo,
        ]);
    }
}
