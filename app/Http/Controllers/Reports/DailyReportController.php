<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\DailyReportFiltersRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reports\DailyOverview;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Daily report page. The Overview tab carries the two card rows of the day; the money tabs arrive with the money
 * reports and read the same filters. The page takes a range up to 366 days.
 */
final class DailyReportController extends Controller
{
    public function __invoke(DailyReportFiltersRequest $request, Property $property, DailyOverview $overview): Response
    {
        /** @var User $user */
        $user = $request->user();
        $from = $request->fromDate();
        $to = $request->toDate() ?? $from;
        $cards = $overview->forRange($property, CarbonImmutable::parse($from), CarbonImmutable::parse($to));

        return Inertia::render('reports/daily-report', [
            'overview' => [...$cards, 'from' => $from, 'to' => $to, 'currency' => (string) ($property->loadMissing('settings')->settings->currency ?? '')],
            'filters' => ['from' => $from, 'to' => $to],
            'businessDate' => $request->businessDate(),
            'canEditLayout' => $user->can(PermissionEnum::SettingsManage->value),
        ]);
    }
}
