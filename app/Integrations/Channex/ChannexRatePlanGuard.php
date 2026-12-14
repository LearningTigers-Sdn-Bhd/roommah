<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

/**
 * Refuses to delete a rate plan that an OTA channel of the property maps, or whose hidden child plan a channel maps.
 *
 * Channex deleted a plan that its Booking.com channel mapped on staging (2026-10-21) and the OTA mapping was lost, so the
 * check is ours. Mapping one occupancy of a per-person plan in the Channex dashboard makes Channex create a hidden child
 * plan of ours and map the OTA rate to that child, which no list of rate plans shows. For every id a channel maps, the
 * plan is read and its parents followed up to ours.
 */
final class ChannexRatePlanGuard
{
    private const int MAX_PAGES = 20;

    private const int MAX_PARENT_STEPS = 5;

    public function __construct(private ChannexClient $client) {}

    /**
     * @throws ChannexRequestFailed a 409 naming the channel, or any other refusal
     */
    public function assertNotMappedToChannel(string $externalRatePlanId, string $propertyId): void
    {
        $parents = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $channels = $this->client->get('/channels', [
                'filter' => ['property_id' => $propertyId],
                'pagination' => ['page' => $page, 'limit' => 100],
            ])['data'] ?? [];

            foreach ($channels as $channel) {
                if (! is_array($channel)) {
                    continue;
                }

                foreach ($channel['attributes']['rate_plans'] ?? [] as $mapping) {
                    $mappedId = $mapping['rate_plan_id'] ?? null;

                    if (is_string($mappedId) && $this->isSelfOrChildOf($mappedId, $externalRatePlanId, $parents)) {
                        $title = (string) ($channel['attributes']['title'] ?? $channel['attributes']['channel'] ?? 'a channel');

                        throw new ChannexRequestFailed(
                            "The rate plan is mapped on {$title}.",
                            409,
                            ['details' => ['channel' => ["is mapped on {$title}"]]],
                        );
                    }
                }
            }

            if (count($channels) < 100) {
                return;
            }
        }
    }

    /**
     * Whether a plan is the given plan or one of its descendants, following `parent_rate_plan` up a few steps.
     *
     * @param  array<string, string|null>  $parents  plan id => parent id, remembered across calls
     */
    private function isSelfOrChildOf(string $planId, string $ancestorId, array &$parents): bool
    {
        for ($step = 0; $step < self::MAX_PARENT_STEPS; $step++) {
            if ($planId === $ancestorId) {
                return true;
            }

            if (! array_key_exists($planId, $parents)) {
                $parents[$planId] = $this->parentOf($planId);
            }

            $parent = $parents[$planId];

            if ($parent === null) {
                return false;
            }

            $planId = $parent;
        }

        return false;
    }

    private function parentOf(string $planId): ?string
    {
        try {
            $parent = $this->client->get("/rate_plans/{$planId}")['data']['relationships']['parent_rate_plan']['data']['id'] ?? null;
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }

            return null;
        }

        return is_string($parent) ? $parent : null;
    }
}
