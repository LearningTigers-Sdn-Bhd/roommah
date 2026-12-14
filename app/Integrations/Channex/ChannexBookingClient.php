<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

/**
 * The booking revisions feed and its acknowledgement. Never the `GET /bookings` endpoints.
 */
final class ChannexBookingClient
{
    public function __construct(private ChannexClient $client) {}

    /**
     * @return list<array<string, mixed>> each with its `id` and its attributes flattened
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function fetchRevisions(string $externalPropertyId): array
    {
        $response = $this->client->get('/booking_revisions/feed', [
            'filter' => ['property_id' => $externalPropertyId],
            'order' => ['inserted_at' => 'asc'],
        ]);

        return array_values(array_map(
            static fn (array $revision): array => ['id' => $revision['id'] ?? null, ...($revision['attributes'] ?? [])],
            is_array($response['data'] ?? null) ? $response['data'] : [],
        ));
    }

    /**
     * A 404 means Channex no longer has the revision, so there is nothing left to acknowledge.
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function acknowledge(string $externalRevisionId): void
    {
        try {
            $this->client->post("/booking_revisions/{$externalRevisionId}/ack");
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }
}
