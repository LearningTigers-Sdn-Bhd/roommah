<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

/**
 * Sends rates, restrictions and availability in as few calls as Channex takes. Channex answers 200 even when it rejects
 * a value and lists the rejects in `meta.warnings`; a warning is a refusal here, so the caller does not mark the change
 * sent.
 */
final class ChannexAriClient
{
    public function __construct(private ChannexClient $client) {}

    /**
     * @param  list<array<string, mixed>>  $values
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function pushRestrictions(array $values): ?string
    {
        return $this->push('/restrictions', $values);
    }

    /**
     * @param  list<array<string, mixed>>  $values
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    public function pushAvailability(array $values): ?string
    {
        return $this->push('/availability', $values);
    }

    /**
     * @param  list<array<string, mixed>>  $values
     *
     * @throws ChannexRetryLater
     * @throws ChannexRequestFailed
     */
    private function push(string $path, array $values): ?string
    {
        $response = $this->client->post($path, ['values' => $values]);
        $warnings = $response['meta']['warnings'] ?? [];

        if ($warnings !== []) {
            throw new ChannexRequestFailed('Channex rejected some values.', 422, ['details' => $warnings]);
        }

        $taskId = $response['data'][0]['id'] ?? null;

        return is_string($taskId) ? $taskId : null;
    }
}
