<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Reports\ArrivalsReport;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the report registry to the definitions this build ships. One line per report: the registry is the only list,
 * so a report cannot be reachable in one place and forgotten in another.
 */
final class ReportServiceProvider extends ServiceProvider
{
    /**
     * The report definitions this build ships.
     *
     * @var list<class-string<ReportDefinition>>
     */
    private const array DEFINITIONS = [
        ArrivalsReport::class,
    ];

    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class, static function (Application $app): ReportRegistry {
            return new ReportRegistry(array_map(
                static fn (string $definition): ReportDefinition => $app->make($definition),
                self::DEFINITIONS,
            ));
        });
    }
}
