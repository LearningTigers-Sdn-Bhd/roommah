<?php

declare(strict_types=1);

namespace App\Services\Platform;

use RuntimeException;

final class ProductionSettings
{
    public static function verify(): void
    {
        if (config('app.debug') || config('app.debug_requested')) {
            throw new RuntimeException('Disable APP_DEBUG before starting production.');
        }

        foreach (['app.key', 'guests.index_key'] as $key) {
            if (blank(config($key))) {
                throw new RuntimeException("Configure $key from the key vault before starting production.");
            }
        }

        foreach (['cache.default', 'session.driver', 'queue.default', 'ttlock.queue_connection'] as $key) {
            if (config($key) !== 'redis') {
                throw new RuntimeException("Set $key to redis before starting production.");
            }
        }

        if (config('queue.connections.redis.retry_after') <= config('horizon.defaults.supervisor-1.timeout')) {
            throw new RuntimeException('Set REDIS_QUEUE_RETRY_AFTER above the Horizon worker timeout.');
        }
    }
}
