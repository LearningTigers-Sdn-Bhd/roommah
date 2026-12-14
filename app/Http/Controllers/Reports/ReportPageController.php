<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Reports\ReportKey;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reports\ReportPageBuilder;
use App\Services\Reports\ReportRegistry;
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
    ): Response {
        $definition = $registry->definition(ReportKey::from($report));
        $filters = $request->filters();
        $rows = $definition->rows($property, $filters);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('reports/show', $builder->build(
            property: $property,
            report: $definition,
            filters: $filters,
            rows: $rows,
            sort: $request->string('sort')->toString(),
            page: max(1, $request->integer('page', 1)),
            request: $request,
            canEditLayout: $user->can(PermissionEnum::SettingsManage->value),
        ));
    }
}
