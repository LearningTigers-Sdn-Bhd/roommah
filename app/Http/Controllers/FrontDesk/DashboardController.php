<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Data\Property\CurrentPropertyData;
use App\Enums\FrontDesk\DashboardTab;
use App\Enums\FrontDesk\PerformancePreset;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\Dashboard\DashboardAlert;
use App\Services\FrontDesk\Dashboard\DashboardTiles;
use App\Services\FrontDesk\Dashboard\DashboardTodo;
use App\Services\FrontDesk\Performance\PerformancePeriod;
use App\Services\FrontDesk\Performance\PerformanceSummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Thin controller for the operational ("Today") and management ("Performance") Front Desk Dashboard tabs.
 */
final class DashboardController extends Controller
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private DashboardAlert $alert,
        private DashboardTiles $tiles,
        private DashboardTodo $todo,
        private PerformanceSummary $performance,
    ) {}

    public function home(Request $request, Property $property): Response
    {
        if ($request->user()?->can(PermissionEnum::FrontDeskView->value)) {
            return $this->dashboard($request, $property, DashboardTab::Today);
        }

        return Inertia::render('property/dashboard', [
            'property' => CurrentPropertyData::fromProperty($property),
            'stays' => null,
        ]);
    }

    public function show(Request $request, Property $property): Response
    {
        return $this->dashboard($request, $property, DashboardTab::Performance);
    }

    private function dashboard(Request $request, Property $property, DashboardTab $default): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canViewReports = $user->can(PermissionEnum::ReportsView->value);
        $canViewReservations = $user->can(PermissionEnum::ReservationsView->value);

        $tabInput = $request->query('tab');
        $requestedTab = is_string($tabInput) ? DashboardTab::tryFrom($tabInput) : null;
        $tab = $canViewReports
            ? ($requestedTab ?? $default)
            : DashboardTab::Today;

        $property->loadMissing('settings');
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $businessDate = $this->currentBusinessDate->date($property) ?? CarbonImmutable::now($timeZone)->startOfDay();
        $alertState = $this->alert->forProperty($property);

        $props = [
            'property' => CurrentPropertyData::fromProperty($property),
            'stays' => null,
            'tab' => $tab->value,
            'canViewPerformance' => $canViewReports,
            'currency' => $property->settings->currency ?? 'MYR',
            'dateContext' => $alertState,
            'permissions' => [
                'can_view_reservations' => $canViewReservations,
                'can_manage_reservations' => $user->can(PermissionEnum::ReservationsManage->value),
                'can_check_in' => $user->can(PermissionEnum::FrontDeskCheckIn->value),
                'can_check_out' => $user->can(PermissionEnum::FrontDeskCheckOut->value),
                'can_view_reports' => $canViewReports,
            ],
        ];

        if ($tab === DashboardTab::Performance) {
            $earliest = $this->performance->earliestDate($property);
            $period = PerformancePeriod::fromRequest(
                $request->query('period'),
                $request->query('month'),
                $businessDate,
                $earliest,
            );

            $props['presets'] = PerformancePreset::options();
            $props['pickableMonths'] = PerformancePeriod::pickableMonths($businessDate, $earliest);
            $props['earliestDate'] = $earliest?->toDateString();
            $props['performance'] = $this->performance->forPeriod($property, $period);
        } else {
            $props['tiles'] = $this->tiles->forDate($property, $businessDate, $canViewReservations, $canViewReports, $user->can(PermissionEnum::GuestsView->value));
            $props['stays'] = $canViewReservations ? array_intersect_key($props['tiles'], array_flip(['arrivals', 'departures', 'in_house'])) : null;
            $props['todo'] = $this->todo->forDate($property, $businessDate, $user);
        }

        return Inertia::render('property/dashboard', $props);
    }
}
