<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelPropertyStatus;
use App\Enums\Channels\ChannelProvider;
use App\Enums\Channels\ChannelSellMode;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelManagerDriver;
use App\Services\Channels\ChannelStructurePreview;
use App\Services\Channels\ChannelStructureRequest;
use App\Services\Channels\ChannelStructureSyncFailed;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sends the property, its room types and its rate plans to Channex. Running it again updates the same records and never
 * duplicates them. The Channex ids are saved even when the sync stops part-way, so the next run updates them.
 *
 * `$admin` is null for the sync after staff changed the structure (the activity log then has no causer).
 */
final class SyncChannelStructure
{
    public function __construct(
        private ChannelStructurePreview $preview,
        private ChannelStructureRequest $request,
        private ChannelManagerDriver $driver,
        private QueueChannelFullSync $queueFullSync,
        private QueueChannelPairRefresh $queuePairRefresh,
    ) {}

    /**
     * @param  (Closure(int, int): void)|null  $onProgress
     */
    public function __invoke(?User $admin, Property $property, ?Closure $onProgress = null): ChannelActionResult
    {
        if (blank(config('services.channex.api_key'))) {
            return ChannelActionResult::failed(__('Channex is not set up on this server.'));
        }

        $lock = Cache::lock("channel-structure-sync:{$property->id}", 900);

        if (! $lock->get()) {
            return ChannelActionResult::failed(__('A sync of this property is already running.'));
        }

        try {
            return $this->sync($admin, $property, $onProgress);
        } finally {
            $lock->release();
        }
    }

    private function sync(?User $admin, Property $property, ?Closure $onProgress): ChannelActionResult
    {
        $property->loadMissing('settings');
        $structure = $this->preview->forProperty($property);

        if ($structure->blockedReason !== null) {
            return ChannelActionResult::failed($structure->blockedReason);
        }

        $channelProperty = ChannelProperty::query()
            ->with(['roomTypeMappings', 'ratePlanMappings'])
            ->where('property_id', $property->id)
            ->first();
        $firstSync = $channelProperty === null;

        try {
            $result = $this->driver->syncStructure(
                $this->request->forProperty($property, $structure, $channelProperty),
                $onProgress,
            );
        } catch (ChannelStructureSyncFailed $failure) {
            $this->save($admin, $property, $failure->partial, ChannelPropertyStatus::Error, $failure->getMessage(), $this->request->sellModes($structure), $firstSync);

            return ChannelActionResult::failed($failure->getMessage());
        }

        $channelProperty = $this->save($admin, $property, $result, ChannelPropertyStatus::Synced, null, $this->request->sellModes($structure), $firstSync);

        if ($firstSync && $channelProperty !== null) {
            ($this->queueFullSync)($channelProperty);
        }

        return ChannelActionResult::ok(__(':rooms room types and :plans rate plans sent to Channex.', [
            'rooms' => $structure->roomTypeCount(),
            'plans' => $structure->ratePlanCount(),
        ]));
    }

    /**
     * Save the ids Channex gave and the sync state. A failure before the property exists at Channex saves nothing.
     *
     * @param  array{property_id: string|null, room_types: array<int, array{id: string, rate_plans: array<int, string>}>}  $result
     * @param  array<string, ChannelSellMode>  $sellModes
     */
    private function save(?User $admin, Property $property, array $result, ChannelPropertyStatus $status, ?string $error, array $sellModes, bool $firstSync): ?ChannelProperty
    {
        if ($result['property_id'] === null) {
            return null;
        }

        $changedPairs = [];

        $channelProperty = DB::transaction(function () use ($admin, $property, $result, $status, $error, $sellModes, $firstSync, &$changedPairs): ChannelProperty {
            $channelProperty = ChannelProperty::query()->updateOrCreate(
                ['property_id' => $property->id],
                [
                    'provider' => ChannelProvider::Channex,
                    'external_property_id' => $result['property_id'],
                    'status' => $status,
                    'last_error' => $error,
                    ...($status === ChannelPropertyStatus::Synced ? ['structure_synced_at' => now()] : []),
                ],
            );

            foreach ($result['room_types'] as $roomTypeId => $roomType) {
                ChannelRoomTypeMapping::query()->updateOrCreate(
                    ['channel_property_id' => $channelProperty->id, 'room_type_id' => $roomTypeId],
                    ['external_room_type_id' => $roomType['id']],
                );

                foreach ($roomType['rate_plans'] as $ratePlanId => $externalId) {
                    $mapping = ChannelRatePlanMapping::query()->updateOrCreate(
                        ['channel_property_id' => $channelProperty->id, 'rate_plan_id' => $ratePlanId, 'room_type_id' => $roomTypeId],
                        ['external_rate_plan_id' => $externalId, 'sell_mode' => $sellModes["{$roomTypeId}:{$ratePlanId}"] ?? ChannelSellMode::PerRoom],
                    );

                    if (! $firstSync && ($mapping->wasRecentlyCreated || $mapping->wasChanged(['sell_mode', 'external_rate_plan_id']))) {
                        $changedPairs[] = [$roomTypeId, $ratePlanId];
                    }
                }
            }

            $synced = $status === ChannelPropertyStatus::Synced;

            activity()
                ->performedOn($property)
                ->causedBy($admin)
                ->event($synced ? 'channel.structure_synced' : 'channel.structure_sync_failed')
                ->withProperties(['property_id' => $property->id, 'room_types' => count($result['room_types']), 'error' => $error])
                ->log($synced ? 'Structure synced to Channex' : 'Structure sync to Channex failed');

            return $channelProperty;
        });

        if ($changedPairs !== []) {
            ($this->queuePairRefresh)($channelProperty, $changedPairs);
        }

        return $channelProperty;
    }
}
