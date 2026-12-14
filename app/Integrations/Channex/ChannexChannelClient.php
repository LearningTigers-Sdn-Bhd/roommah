<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

/**
 * The Channel API: adapters, connection tests, the OTA's rooms and rates, and the connection lifecycle. Nothing here
 * touches the database.
 */
final class ChannexChannelClient
{
    public function __construct(private ChannexClient $client) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function adapter(string $adapterCode): array
    {
        return $this->client->get('/channels/adapter', ['code' => $adapterCode])['data'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{success: bool, errors: mixed}
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function testConnection(string $adapterCode, array $settings): array
    {
        $data = $this->client->post('/channels/test_connection', ['channel' => $adapterCode, 'settings' => $settings])['data'] ?? [];

        return ['success' => ($data['success'] ?? false) === true, 'errors' => $data['errors'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function mappingDetails(string $adapterCode, array $settings): array
    {
        return $this->client->post('/channels/mapping_details', ['channel' => $adapterCode, 'settings' => $settings])['data'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function createChannel(array $payload): array
    {
        $data = $this->client->post('/channels', ['channel' => $payload])['data'] ?? [];

        return ['id' => $data['id'] ?? null, ...($data['attributes'] ?? [])];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function updateChannel(string $externalChannelId, array $payload): array
    {
        $data = $this->client->put("/channels/{$externalChannelId}", ['channel' => $payload])['data'] ?? [];

        return ['id' => $data['id'] ?? $externalChannelId, ...($data['attributes'] ?? [])];
    }

    /**
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function activate(string $externalChannelId): void
    {
        $this->client->post("/channels/{$externalChannelId}/activate");
    }

    /**
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function deactivate(string $externalChannelId): void
    {
        $this->client->post("/channels/{$externalChannelId}/deactivate");
    }

    /**
     * A 404 means Channex no longer has the connection, so there is nothing left to remove.
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function deleteChannel(string $externalChannelId): void
    {
        try {
            $this->client->delete("/channels/{$externalChannelId}");
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }

    /**
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function loadFutureReservations(string $externalChannelId): void
    {
        $this->client->post("/channels/{$externalChannelId}/execute/load_future_reservations");
    }
}
