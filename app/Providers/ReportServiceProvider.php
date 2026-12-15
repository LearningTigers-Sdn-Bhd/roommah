<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Reports\ArrivalsReport;
use App\Services\Reports\BoatManifestReport;
use App\Services\Reports\BookingChangesReport;
use App\Services\Reports\BookingPerformanceReport;
use App\Services\Reports\CashUpReport;
use App\Services\Reports\CheckedOutReport;
use App\Services\Reports\DailyChargesReport;
use App\Services\Reports\DailyRevenueReport;
use App\Services\Reports\DeparturesReport;
use App\Services\Reports\DepositLiabilityReport;
use App\Services\Reports\FacilityBookingsReport;
use App\Services\Reports\FolioLedgerReport;
use App\Services\Reports\HistoryForecastReport;
use App\Services\Reports\HousekeepingItemsReport;
use App\Services\Reports\HousekeepingLogReport;
use App\Services\Reports\HouseStatusReport;
use App\Services\Reports\InHouseReport;
use App\Services\Reports\MealCountsReport;
use App\Services\Reports\NightAuditHistoryReport;
use App\Services\Reports\NonNationalGuestsReport;
use App\Services\Reports\OccupancyByRoomTypeReport;
use App\Services\Reports\OccupancyReport;
use App\Services\Reports\OnTheBooksReport;
use App\Services\Reports\OutstandingBalanceReport;
use App\Services\Reports\PaymentsReport;
use App\Services\Reports\PoliceReport;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportRegistry;
use App\Services\Reports\RevenueReport;
use App\Services\Reports\TaxReport;
use App\Services\Reports\TourismTaxByUnitReport;
use App\Services\Reports\TransferManifestReport;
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
        DeparturesReport::class,
        InHouseReport::class,
        CheckedOutReport::class,
        HouseStatusReport::class,
        RevenueReport::class,
        DailyRevenueReport::class,
        DailyChargesReport::class,
        TaxReport::class,
        PaymentsReport::class,
        FolioLedgerReport::class,
        OutstandingBalanceReport::class,
        DepositLiabilityReport::class,
        PoliceReport::class,
        NonNationalGuestsReport::class,
        TourismTaxByUnitReport::class,
        OccupancyReport::class,
        HistoryForecastReport::class,
        OnTheBooksReport::class,
        BookingChangesReport::class,
        BookingPerformanceReport::class,
        OccupancyByRoomTypeReport::class,
        NightAuditHistoryReport::class,
        HousekeepingItemsReport::class,
        HousekeepingLogReport::class,
        CashUpReport::class,
        MealCountsReport::class,
        BoatManifestReport::class,
        TransferManifestReport::class,
        FacilityBookingsReport::class,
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
