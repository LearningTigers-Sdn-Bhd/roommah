<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Exceptions\ActionRefused;
use Closure;
use Illuminate\Support\Facades\DB;
use PDO;

final class AuditLock
{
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
        $key = 'roommah:night-audit:'.$propertyId;

        if (! $this->call($pdo, 'SELECT pg_try_advisory_lock(hashtextextended(?, 0))', $key)) {
            throw ActionRefused::because(__('An audit already owns this business date.'), 'already_running', 409);
        }

        try {
            return $work();
        } finally {
            $this->call($pdo, 'SELECT pg_advisory_unlock(hashtextextended(?, 0))', $key);
        }
    }

    private function call(PDO $pdo, string $sql, string $key): bool
    {
        $statement = $pdo->prepare('SELECT CASE WHEN ('.$sql.') THEN 1 ELSE 0 END');
        $statement->execute([$key]);

        return (int) $statement->fetchColumn() === 1;
    }
}
