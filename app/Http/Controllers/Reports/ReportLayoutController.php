<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Actions\Reports\LogIdentityExport;
use App\Actions\Reports\LogReportExport;
use App\Actions\Reports\ResetReportLayout;
use App\Actions\Reports\UpdateReportLayout;
use App\Enums\Reports\ReportKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\PreviewReportLayoutRequest;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Http\Requests\Reports\UpdateReportLayoutRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reports\HasNote;
use App\Services\Reports\HasPrintView;
use App\Services\Reports\HasTotals;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportPdf;
use App\Services\Reports\ReportRegistry;
use App\Services\Reports\ShowsIdentityNumbers;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shared layout endpoints of every report: save, reset and preview. `settings.manage` guards all three, on top of
 * `reports.view`. The preview renders the real PDF of the dates with the unsaved layout, so a wide report shows its
 * orientation before it is saved.
 */
final class ReportLayoutController extends Controller
{
    public function __construct(
        private ReportRegistry $registry,
        private ReportLayoutResolver $layoutResolver,
    ) {}

    public function update(UpdateReportLayoutRequest $request, Property $property, string $report, UpdateReportLayout $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $update($actor, $property, $this->definition($report), $request->orientation(), $request->layoutColumns());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Layout saved.')]);

        return back();
    }

    public function destroy(ReportFiltersRequest $request, Property $property, string $report, ResetReportLayout $reset): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $reset($actor, $property, $this->definition($report));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Layout reset to the default.')]);

        return back();
    }

    public function preview(
        PreviewReportLayoutRequest $request,
        Property $property,
        string $report,
        ReportPdf $reportPdf,
        LogReportExport $logExport,
        LogIdentityExport $logIdentity,
    ): Response {
        $definition = $this->definition($report);
        $filters = $request->filters();
        $layout = $this->layoutResolver->fromDraft($property, $definition, $request->orientation(), $request->layoutColumns());
        $rows = $definition->rows($property, $filters);

        /** @var User $actor */
        $actor = $request->user();
        $identity = $definition instanceof ShowsIdentityNumbers
            && $definition->exportHasIdentityNumbers($property, $definition->key(), $filters, $rows);
        $logExport($actor, $property, $definition->key(), $filters, count($rows), null, $identity);

        if ($identity) {
            $logIdentity($actor, $property, $definition->key(), $filters, count($rows), null);
        }

        $print = $definition instanceof HasPrintView ? $definition : null;

        return $reportPdf->make(
            property: $property,
            key: $definition->key(),
            title: $definition->label(),
            from: $filters->from,
            to: $filters->to,
            layout: $layout,
            rows: $rows,
            totals: $definition instanceof HasTotals ? $definition->totals($rows) : null,
            note: $definition instanceof HasNote ? $definition->note($property, $filters) : null,
            view: $print?->printView() ?? 'pdf.report',
            extra: $print?->printData($property, $filters, $rows) ?? [],
        )->stream($reportPdf->filename($definition->key(), $filters->from, $filters->to));
    }

    private function definition(string $report): ReportDefinition
    {
        return $this->registry->definition(ReportKey::from($report));
    }
}
