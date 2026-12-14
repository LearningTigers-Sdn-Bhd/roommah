<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Reports\GuestListTab;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reports\GuestListCounts;
use App\Services\Reports\ReportPageBuilder;
use App\Services\Reports\ReportRegistry;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Guest list page: four tabs over the reports of the same name (Arrivals, In-house, Departures, Checked out). The
 * open tab is its own report, with its own layout and exports; the page sends its count with each tab.
 */
final class GuestListController extends Controller
{
    public function __invoke(
        ReportFiltersRequest $request,
        Property $property,
        ReportRegistry $registry,
        ReportPageBuilder $builder,
        GuestListCounts $counts,
    ): Response {
        $tab = GuestListTab::fromQuery($request->query('tab'));
        $key = $tab->reportKey();
        $filters = $request->filters();
        $definition = $registry->definition($key);
        $rows = $definition->rows($property, $filters);
        $countsFor = $counts->forRange($property, $filters->from, $filters->to);

        /** @var User $user */
        $user = $request->user();
        $page = $builder->build(
            property: $property,
            report: $definition,
            filters: $filters,
            rows: $rows,
            sort: $request->string('sort')->toString(),
            page: max(1, $request->integer('page', 1)),
            request: $request,
            canEditLayout: $user->can(PermissionEnum::SettingsManage->value),
        );

        return Inertia::render('reports/guest-list', [
            ...$page->toArray(),
            'tabs' => [
                ['value' => GuestListTab::Arrivals->value, 'label' => GuestListTab::Arrivals->label(), 'count' => $countsFor['arrivals']],
                ['value' => GuestListTab::InHouse->value, 'label' => GuestListTab::InHouse->label(), 'count' => $countsFor['in_house']],
                ['value' => GuestListTab::Departures->value, 'label' => GuestListTab::Departures->label(), 'count' => $countsFor['departures']],
                ['value' => GuestListTab::CheckedOut->value, 'label' => GuestListTab::CheckedOut->label(), 'count' => $countsFor['checked_out']],
            ],
            'tab' => $tab->value,
        ]);
    }
}
