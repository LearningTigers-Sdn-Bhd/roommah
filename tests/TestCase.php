<?php

declare(strict_types=1);

namespace Tests;

use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Render pages without the built frontend files, so the suite needs no
     * `npm run build`.
     */
    protected bool $fakesVite = true;

    protected function setUp(): void
    {
        parent::setUp();

        $slowQueries = Log::channel('daily');
        DB::listen(static function (QueryExecuted $query) use ($slowQueries): void {
            if ($query->time >= 100) {
                // Literal SQL and bindings can contain guest data.
                $slowQueries->warning('Slow test query', [
                    'milliseconds' => $query->time,
                    'fingerprint' => hash('sha256', $query->sql),
                ]);
            }
        });

        if ($this->fakesVite) {
            $this->withoutVite();
        }

        // A running `npm run dev` would otherwise get an SSR request for every page, which is slow and fails tests.
        config(['inertia.ssr.enabled' => false]);

        // A fixed moment keeps dated rules away from the real calendar. A test
        // that needs another moment travels there itself.
        $this->travelTo(CarbonImmutable::parse('2026-10-14 12:00', 'UTC'));
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
