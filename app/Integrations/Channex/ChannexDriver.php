<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

use App\Services\Channels\ChannelManagerDriver;
use Closure;

/**
 * The Channex implementation of every channel manager call, one resource client per Channex area.
 */
final class ChannexDriver implements ChannelManagerDriver
{
    public function __construct(
        private ChannexStructureClient $structure,
        private ChannexAriClient $ari,
        private ChannexBookingClient $bookings,
        private ChannexChannelClient $channels,
    ) {}

    public function syncStructure(array $structure, ?Closure $onProgress = null): array
    {
        return $this->structure->sync($structure, $onProgress);
    }

    public function removeRatePlan(string $externalRatePlanId): void
    {
        $this->structure->removeRatePlan($externalRatePlanId);
    }

    public function removeRoomType(string $externalRoomTypeId): void
    {
        $this->structure->removeRoomType($externalRoomTypeId);
    }

    public function pushRestrictions(array $values): ?string
    {
        return $this->ari->pushRestrictions($values);
    }

    public function pushAvailability(array $values): ?string
    {
        return $this->ari->pushAvailability($values);
    }

    public function fetchRevisions(string $externalPropertyId): array
    {
        return $this->bookings->fetchRevisions($externalPropertyId);
    }

    public function acknowledge(string $externalRevisionId): void
    {
        $this->bookings->acknowledge($externalRevisionId);
    }

    public function adapter(string $adapterCode): array
    {
        return $this->channels->adapter($adapterCode);
    }

    public function testConnection(string $adapterCode, array $settings): array
    {
        return $this->channels->testConnection($adapterCode, $settings);
    }

    public function mappingDetails(string $adapterCode, array $settings): array
    {
        return $this->channels->mappingDetails($adapterCode, $settings);
    }

    public function createChannel(array $payload): array
    {
        return $this->channels->createChannel($payload);
    }

    public function updateChannel(string $externalChannelId, array $payload): array
    {
        return $this->channels->updateChannel($externalChannelId, $payload);
    }

    public function activate(string $externalChannelId): void
    {
        $this->channels->activate($externalChannelId);
    }

    public function deactivate(string $externalChannelId): void
    {
        $this->channels->deactivate($externalChannelId);
    }

    public function deleteChannel(string $externalChannelId): void
    {
        $this->channels->deleteChannel($externalChannelId);
    }

    public function loadFutureReservations(string $externalChannelId): void
    {
        $this->channels->loadFutureReservations($externalChannelId);
    }
}
