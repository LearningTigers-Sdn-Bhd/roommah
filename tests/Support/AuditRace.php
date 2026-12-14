<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Exceptions\ActionRefused;
use Closure;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;
use PDO;
use Pdo\Pgsql;
use RuntimeException;

final class AuditRace
{
    /**
     * Workers cannot see the test's uncommitted fixtures. Give them their own
     * migrated schema, including foreign keys and the immutable ledger triggers.
     *
     * @param  Closure(): void  $test
     */
    public static function isolated(Closure $test): void
    {
        $schema = 'audit_race_'.bin2hex(random_bytes(12));
        self::configure($schema, DB::getDatabaseName());
        $connection = DB::connection($schema);
        $connection->statement("CREATE SCHEMA {$schema}");

        try {
            DB::usingConnection($schema, static function () use ($schema, $test): void {
                if (DB::scalar('SELECT current_schema()') !== $schema
                    || Artisan::call('migrate', ['--env' => 'testing', '--database' => $schema]) !== 0) {
                    throw new RuntimeException('Could not prepare the isolated audit schema.');
                }

                $test();
            });
        } finally {
            $connection->statement("DROP SCHEMA {$schema} CASCADE");
            DB::purge($schema);
            Config::set("database.connections.{$schema}", null);
        }
    }

    /**
     * Use a static closure capturing IDs only. Results stay in worker order.
     * With atTransaction, both transactions must begin before either proceeds.
     *
     * @param  Closure(int): string  $worker
     * @return array{string, string}
     */
    public static function run(Closure $worker, bool $atTransaction = false): array
    {
        $schema = DB::getDefaultConnection();
        if (! str_starts_with($schema, 'audit_race_')) {
            throw new LogicException('Run workers inside AuditRace::isolated().');
        }

        $barrier = 'gate_'.bin2hex(random_bytes(12));
        DB::statement("CREATE SEQUENCE {$barrier}");
        $database = DB::getDatabaseName();
        $instant = now();
        // The generated Pest test class does not exist in the worker process.
        $work = $worker->bindTo(null, null) ?? throw new LogicException('Workers cannot capture the test case.');
        $tasks = [];

        foreach ([0, 1] as $index) {
            $tasks[] = static function () use ($schema, $database, $instant, $barrier, $atTransaction, $work, $index): string {
                self::configure($schema, $database);
                DB::setDefaultConnection($schema);
                Date::setTestNow($instant);
                if (DB::scalar('SELECT current_schema()') !== $schema) {
                    throw new RuntimeException('Worker is not in the isolated audit schema.');
                }

                if ($atTransaction) {
                    Event::listen(TransactionBeginning::class, static function () use ($barrier): void {
                        self::synchronize($barrier);
                    });
                } else {
                    self::synchronize($barrier);
                }

                try {
                    return $work($index);
                } catch (ActionRefused $refusal) {
                    return 'refused:'.$refusal->errorCode;
                }
            };
        }

        [$first, $second] = Concurrency::createProcessDriver()->run($tasks, timeout: 20);
        if ((int) DB::scalar("SELECT last_value FROM {$barrier}") !== 2) {
            throw new RuntimeException('Both workers must reach the race barrier.');
        }

        return [$first, $second];
    }

    private static function configure(string $schema, string $database): void
    {
        if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || ! preg_match('/_test(?:_\d+)?\z/', $database)) {
            throw new LogicException('Audit races require a PostgreSQL test database.');
        }

        Config::set("database.connections.{$schema}", [
            ...Config::array('database.connections.pgsql'),
            'url' => null,
            'database' => $database,
            'search_path' => $schema,
        ]);
    }

    private static function synchronize(string $barrier): void
    {
        static $arrived = false;
        if ($arrived) {
            return;
        }
        $arrived = true;

        // NOTIFY would wait for commit on the competing transaction's session.
        Config::set('database.connections.rendezvous', Config::array('database.connections.'.DB::getDefaultConnection()));
        $signal = DB::connection('rendezvous');
        $pdo = $signal->getPdo();
        if (! $pdo instanceof Pgsql) {
            throw new LogicException('The race barrier requires PostgreSQL notifications.');
        }

        $signal->statement("LISTEN {$barrier}");
        if ((int) $signal->scalar("SELECT nextval('{$barrier}')") === 2) {
            $signal->statement("NOTIFY {$barrier}");
        } elseif ($pdo->getNotify(PDO::FETCH_ASSOC, 10_000) === false) {
            throw new RuntimeException('The other audit worker did not reach the barrier.');
        }
    }
}
