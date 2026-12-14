<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Actions\Reports\LogIdentityExport;
use App\Actions\Reports\LogReportExport;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Enums\Reports\ReportKey;
use App\Enums\Reports\SpreadsheetFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ExportReportRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reports\HasNote;
use App\Services\Reports\HasTotals;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportPage;
use App\Services\Reports\ReportPdf;
use App\Services\Reports\ReportRegistry;
use App\Services\Reports\ReportSpreadsheet;
use App\Services\Reports\ShowsIdentityNumbers;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The shared export endpoints of every report. `{report}` is a report key and `reports.view` guards the route. The
 * browser sends the dates, the sort and the selected row keys, never row data: the server runs the rows again with the
 * saved layout, so a key outside the dates or the property is dropped. Every export is logged; one that carries a full
 * identity number is logged again, without the number.
 */
final class ReportExportController extends Controller
{
    public function __construct(
        private ReportRegistry $registry,
        private ReportLayoutResolver $layoutResolver,
        private ReportPage $reportPage,
        private LogReportExport $logExport,
        private LogIdentityExport $logIdentity,
    ) {}

    public function pdf(ExportReportRequest $request, Property $property, string $report, ReportPdf $reportPdf): Response
    {
        [$definition, $filters, $layout, $rows] = $this->prepare($request, $property, $report);
        $this->log($request, $property, $definition, $filters, $rows, null);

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
        )->stream($reportPdf->filename($definition->key(), $filters->from, $filters->to));
    }

    public function spreadsheet(ExportReportRequest $request, Property $property, string $report, ReportSpreadsheet $spreadsheet): BinaryFileResponse|StreamedResponse
    {
        $format = $request->spreadsheetFormat();
        [$definition, $filters, $layout, $rows] = $this->prepare($request, $property, $report);
        $this->log($request, $property, $definition, $filters, $rows, $format);

        return $spreadsheet->download(
            layout: $layout,
            rows: $rows,
            format: $format,
            totals: $definition instanceof HasTotals ? $definition->totals($rows) : null,
            currency: (string) ($property->loadMissing('settings')->settings->currency ?? ''),
            filename: $definition->key()->value.'-'.$filters->from.($filters->to === $filters->from ? '' : '-'.$filters->to).'.'.$format->value,
        );
    }

    /**
     * @return array{0: ReportDefinition, 1: ReportFilters, 2: ReportLayoutData, 3: list<ReportRow>}
     */
    private function prepare(ExportReportRequest $request, Property $property, string $report): array
    {
        $definition = $this->registry->definition(ReportKey::from($report));
        $filters = $request->filters();
        $layout = $this->layoutResolver->resolve($property, $definition);

        return [
            $definition,
            $filters,
            $layout,
            $this->reportPage->sort(
                $definition->rows($property, $filters, $request->rowKeys()),
                $request->sortKey(),
                $definition->defaultSort(),
                $layout->visibleKeys(),
                $definition->fixedOrder(),
            )[0],
        ];
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    private function log(ExportReportRequest $request, Property $property, ReportDefinition $definition, ReportFilters $filters, array $rows, ?SpreadsheetFormat $format): void
    {
        /** @var User $user */
        $user = $request->user();
        $identity = $definition instanceof ShowsIdentityNumbers
            && $definition->exportHasIdentityNumbers($property, $definition->key(), $filters, $rows);

        ($this->logExport)($user, $property, $definition->key(), $filters, count($rows), $format, $identity);

        if ($identity) {
            ($this->logIdentity)($user, $property, $definition->key(), $filters, count($rows), $format);
        }
    }
}
