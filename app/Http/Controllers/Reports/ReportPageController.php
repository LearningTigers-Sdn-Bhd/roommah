<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Reports\ReportKey;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Reports\ReportPageBuilder;
use App\Services\Reports\ReportRegistry;
use App\Services\Staff\ActivePropertyStaff;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One report page: the opened report's rows, layout and totals. The report is the `{report}` route parameter and the
 * `reports.show` route serves every key, so a new report needs no new page controller.
 */
final class ReportPageController extends Controller
{
    public function __invoke(
        ReportFiltersRequest $request,
        Property $property,
        string $report,
        ReportRegistry $registry,
        ReportPageBuilder $builder,
        HousekeepingDate $housekeepingDate,
        ActivePropertyStaff $staff,
    ): Response {
        $definition = $registry->definition(ReportKey::from($report));
        $filters = $request->filters();
        $rows = $definition->rows($property, $filters);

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

        if ($definition->key() !== ReportKey::HouseStatus) {
            return Inertia::render('reports/show', $page);
        }

        // The tile board needs every row, so it does not page.
        return Inertia::render('reports/house-status', [
            ...$page->toArray(),
            'tiles' => $rows,
            'isToday' => $filters->from === $housekeepingDate->for($property)->toDateString(),
            'staff' => $staff->optionsFor($property),
            'canUpdate' => $user->can(PermissionEnum::HousekeepingUpdate->value),
            'canEditTimes' => $user->can(PermissionEnum::HousekeepingEditTimes->value),
        ]);
    }
}
