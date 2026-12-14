<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Exceptions\ActionRefused;
use Closure;
use Illuminate\Support\Facades\DB;
use PDO;

final class AuditLock
{
    private const string PREFIX = 'roommah:night-audit:';

    /**
     * Session lock survives per-item commits and disappears when a killed worker disconnects.
     * Use the same physical session for acquire/release; a reconnect cannot release another worker's lock.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(int $propertyId, Closure $work): mixed
    {
        $pdo = DB::connection()->getPdo();
        $key = self::PREFIX.$propertyId;

        if (! $this->call($pdo, 'pg_try_advisory_lock', $key)) {
            throw ActionRefused::because(__('An audit already owns this business date.'), 'already_running', 409);
        }

        try {
            return $work();
        } finally {
            $this->call($pdo, 'pg_advisory_unlock', $key);
        }
    }

    public function held(int $propertyId): bool
    {
        return (bool) DB::scalar(<<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM pg_locks
                WHERE locktype = 'advisory' AND granted AND objsubid = 1
                  AND database = (SELECT oid FROM pg_database WHERE datname = current_database())
                  AND classid::bigint = ((hashtextextended(?, 0) >> 32) & 4294967295)
                  AND objid::bigint = (hashtextextended(?, 0) & 4294967295)
            )
            SQL, [self::PREFIX.$propertyId, self::PREFIX.$propertyId], useReadPdo: false);
    }

    private function call(PDO $pdo, string $function, string $key): bool
    {
        $statement = $pdo->prepare('SELECT '.$function.'(hashtextextended(?, 0))::int');
        $statement->execute([$key]);

        return (int) $statement->fetchColumn() === 1;
    }
}
