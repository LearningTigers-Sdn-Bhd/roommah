<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

use App\Services\Channels\ChannelStructureSyncFailed;
use Closure;

/**
 * Creates and updates the property, its room types and its rate plans at Channex. One class for the structure resource:
 * ids it owns (property_id, room_type_id) are added once they are known, and nothing is ever force-deleted.
 */
final class ChannexStructureClient
{
    private const int PAGE_LIMIT = 100;

    private const int MAX_PAGES = 20;

    public function __construct(
        private ChannexClient $client,
        private ChannexRatePlanGuard $guard,
    ) {}

    /**
     * @param  array{property: array{external_id: string|null, payload: array<string, mixed>}, room_types: array<int, array{external_id: string|null, payload: array<string, mixed>, rate_plans: array<int, array{external_id: string|null, payload: array<string, mixed>}>}>}  $structure
     * @param  (Closure(int, int): void)|null  $onProgress
     * @return array{property_id: string, room_types: array<int, array{id: string, rate_plans: array<int, string>}>}
     *
     * @throws ChannelStructureSyncFailed
     */
    public function sync(array $structure, ?Closure $onProgress = null): array
    {
        $partial = ['property_id' => null, 'room_types' => []];
        $total = 1 + count($structure['room_types']) + array_sum(array_map(
            static fn (array $roomType): int => count($roomType['rate_plans']),
            $structure['room_types'],
        ));
        $done = 0;
        $progress = static function () use (&$done, $total, $onProgress): void {
            $done++;

            if ($onProgress !== null) {
                $onProgress($done, $total);
            }
        };

        try {
            ['id' => $propertyId, 'max_room_types' => $maxRoomTypes, 'max_rate_plans' => $maxRatePlans] = $this->upsertProperty($structure['property']);
            $partial['property_id'] = $propertyId;
            $this->assertWithinLimits($structure, $maxRoomTypes, $maxRatePlans, $partial);
            $progress();
            $existingPlans = $this->existingRatePlans($propertyId);

            foreach ($structure['room_types'] as $roomTypeKey => $roomType) {
                $roomTypeId = $this->upsert('/room_types', 'room_type', $roomType['external_id'], [...$roomType['payload'], 'property_id' => $propertyId]);
                $partial['room_types'][$roomTypeKey] = ['id' => $roomTypeId, 'rate_plans' => []];
                $progress();

                foreach ($roomType['rate_plans'] as $ratePlanKey => $ratePlan) {
                    $partial['room_types'][$roomTypeKey]['rate_plans'][$ratePlanKey] = $this->upsertRatePlan($existingPlans, $ratePlan, $propertyId, $roomTypeId);
                    $progress();
                }
            }
        } catch (ChannexRetryLater $exception) {
            throw new ChannelStructureSyncFailed(__('Channex is busy or not reachable. Try again in a minute.'), $partial, retryLater: true, previous: $exception);
        } catch (ChannexRequestFailed $exception) {
            throw ChannelStructureSyncFailed::fromRefusal($exception, $partial);
        }

        return ['property_id' => $partial['property_id'], 'room_types' => $partial['room_types']];
    }

    /**
     * A rate plan that Channex no longer has is gone already, which is what the caller wants.
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function removeRatePlan(string $externalRatePlanId): void
    {
        try {
            $plan = $this->client->get("/rate_plans/{$externalRatePlanId}");
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status === 404) {
                return;
            }

            throw $exception;
        }

        $propertyId = $plan['data']['relationships']['property']['data']['id'] ?? null;

        if (! is_string($propertyId)) {
            throw new ChannexRequestFailed('Channex did not say which property the rate plan belongs to.', 422);
        }

        $this->guard->assertNotMappedToChannel($externalRatePlanId, $propertyId);
        $this->remove("/rate_plans/{$externalRatePlanId}");
    }

    /**
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function removeRoomType(string $externalRoomTypeId): void
    {
        $this->remove("/room_types/{$externalRoomTypeId}");
    }

    /**
     * Create the property (group on create only), or update it, and read the limits Channex reports.
     *
     * @param  array{external_id: string|null, payload: array<string, mixed>}  $property
     * @return array{id: string, max_room_types: int|null, max_rate_plans: int|null}
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    private function upsertProperty(array $property): array
    {
        $payload = $property['payload'];

        if ($property['external_id'] !== null) {
            unset($payload['group_id']);
        }

        $response = $property['external_id'] === null
            ? $this->client->post('/properties', ['property' => $payload])
            : $this->client->put("/properties/{$property['external_id']}", ['property' => $payload]);
        $attributes = $response['data']['attributes'] ?? [];

        return [
            'id' => $this->idOf($response),
            'max_room_types' => isset($attributes['max_count_of_room_types']) ? (int) $attributes['max_count_of_room_types'] : null,
            'max_rate_plans' => isset($attributes['max_count_of_rate_plans']) ? (int) $attributes['max_count_of_rate_plans'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $structure
     * @param  array{property_id: string|null, room_types: array<int, array{id: string, rate_plans: array<int, string>}>}  $partial
     *
     * @throws ChannelStructureSyncFailed
     */
    private function assertWithinLimits(array $structure, ?int $maxRoomTypes, ?int $maxRatePlans, array $partial): void
    {
        $ratePlans = array_sum(array_map(
            static fn (array $roomType): int => count($roomType['rate_plans']),
            $structure['room_types'],
        ));

        if ($maxRoomTypes !== null && count($structure['room_types']) > $maxRoomTypes) {
            throw new ChannelStructureSyncFailed(__('Channex allows :max room types for this property, and :count were to be sent.', ['max' => $maxRoomTypes, 'count' => count($structure['room_types'])]), $partial);
        }

        if ($maxRatePlans !== null && $ratePlans > $maxRatePlans) {
            throw new ChannelStructureSyncFailed(__('Channex allows :max rate plans for this property, and :count were to be sent.', ['max' => $maxRatePlans, 'count' => $ratePlans]), $partial);
        }
    }

    /**
     * The rate plans Channex holds, as the truth for this sync: by id and by title. Titles are unique per property.
     *
     * @return array{by_id: array<string, array{id: string, title: string, sell_mode: string}>, by_title: array<string, array{id: string, title: string, sell_mode: string}>}
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    private function existingRatePlans(string $propertyId): array
    {
        $byId = [];
        $byTitle = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $items = $this->client->get('/rate_plans', [
                'filter' => ['property_id' => $propertyId],
                'pagination' => ['page' => $page, 'limit' => self::PAGE_LIMIT],
            ])['data'] ?? [];

            foreach ($items as $item) {
                $plan = [
                    'id' => (string) $item['id'],
                    'title' => (string) ($item['attributes']['title'] ?? ''),
                    'sell_mode' => (string) ($item['attributes']['sell_mode'] ?? ''),
                ];
                $byId[$plan['id']] = $plan;
                $byTitle[$plan['title']] = $plan;
            }

            if (count($items) < self::PAGE_LIMIT) {
                break;
            }
        }

        return ['by_id' => $byId, 'by_title' => $byTitle];
    }

    /**
     * Channex refuses to change a plan's `sell_mode`, so a plan it holds in another mode is deleted and created again
     * under the same title. `force` is never sent: a plan an OTA maps is refused by the guard, which is the admin's cue
     * to unmap it first.
     *
     * @param  array{by_id: array<string, array{id: string, title: string, sell_mode: string}>, by_title: array<string, array{id: string, title: string, sell_mode: string}>}  $existing
     * @param  array{external_id: string|null, payload: array<string, mixed>}  $ratePlan
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    private function upsertRatePlan(array $existing, array $ratePlan, string $propertyId, string $roomTypeId): string
    {
        $payload = [...$ratePlan['payload'], 'property_id' => $propertyId, 'room_type_id' => $roomTypeId];
        $found = $existing['by_id'][(string) $ratePlan['external_id']] ?? $existing['by_title'][$payload['title']] ?? null;

        if ($found !== null && $found['sell_mode'] !== $payload['sell_mode']) {
            $this->guard->assertNotMappedToChannel($found['id'], $propertyId);
            $this->remove("/rate_plans/{$found['id']}");
            $found = null;
        }

        return $found === null
            ? $this->idOf($this->client->post('/rate_plans', ['rate_plan' => $payload]))
            : $this->idOf($this->client->put("/rate_plans/{$found['id']}", ['rate_plan' => $payload]));
    }

    /**
     * Update a record, or create it. A record Channex no longer has is created again instead of failing the whole sync.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    private function upsert(string $path, string $key, ?string $externalId, array $payload): string
    {
        if ($externalId !== null) {
            try {
                return $this->idOf($this->client->put("{$path}/{$externalId}", [$key => $payload]));
            } catch (ChannexRequestFailed $exception) {
                if ($exception->status !== 404) {
                    throw $exception;
                }
            }
        }

        return $this->idOf($this->client->post($path, [$key => $payload]));
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function idOf(array $response): string
    {
        return (string) ($response['data']['id'] ?? throw new ChannexRequestFailed('Channex answered without an id.', 502));
    }

    /**
     * A 404 means it is already gone, which is what the caller wants.
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    private function remove(string $path): void
    {
        try {
            $this->client->delete($path);
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }
}
