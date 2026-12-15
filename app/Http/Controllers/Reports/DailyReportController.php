<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Reports\ReportKey;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\DailyReportFiltersRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reports\DailyOverview;
use App\Services\Reports\ReportRegistry;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Daily report page. The Overview tab carries the two card rows of the day; the money tabs arrive with the money
 * reports and read the same filters. The page takes a range up to 366 days.
 */
final class DailyReportController extends Controller
{
    public function __invoke(DailyReportFiltersRequest $request, Property $property, DailyOverview $overview, ReportRegistry $registry): Response
    {
        /** @var User $user */
        $user = $request->user();
        $from = $request->fromDate();
        $to = $request->toDate() ?? $from;
        $cards = $overview->forRange($property, CarbonImmutable::parse($from), CarbonImmutable::parse($to));

        $chargeDays = $registry->definition(ReportKey::DailyCharges)->maxRangeDays();
        $chargeFrom = $chargeDays === null ? $from : (new ReportFilters($from, $to))->clampedFrom($chargeDays);

        return Inertia::render('reports/daily-report', [
            'reports' => $registry->menu($property, $user),
            'overview' => [...$cards, 'from' => $from, 'to' => $to, 'currency' => (string) ($property->loadMissing('settings')->settings->currency ?? '')],
            'filters' => ['from' => $from, 'to' => $to],
            'tabs' => [
                ['value' => 'overview', 'label' => __('Overview'), 'href' => route('reports.daily-report', ['property' => $property->code, 'from' => $from, 'to' => $to]), 'active' => true],
                ['value' => 'revenue', 'label' => __('Revenue'), 'href' => route('reports.show', ['property' => $property->code, 'report' => 'daily-revenue', 'from' => $from, 'to' => $to]), 'active' => false],
                ['value' => 'charges', 'label' => $chargeFrom === $from ? __('Charges') : __('Charges (last :days days)', ['days' => $chargeDays]), 'href' => route('reports.show', ['property' => $property->code, 'report' => 'daily-charges', 'from' => $chargeFrom, 'to' => $to]), 'active' => false],
                ['value' => 'cashier', 'label' => __('Cashier activity'), 'href' => route('reports.show', ['property' => $property->code, 'report' => 'payments', 'from' => $from, 'to' => $to]), 'active' => false],
            ],
            'businessDate' => $request->businessDate(),
            'canEditLayout' => $user->can(PermissionEnum::SettingsManage->value),
        ]);
    }
}
