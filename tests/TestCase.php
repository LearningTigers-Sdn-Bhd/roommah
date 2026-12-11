<?php

declare(strict_types=1);

namespace Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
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

        if ($this->fakesVite) {
            $this->withoutVite();
        }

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
