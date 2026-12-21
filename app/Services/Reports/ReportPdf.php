<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;
use App\Support\SafePdfFactory;
use Barryvdh\DomPDF\PDF;
use Carbon\CarbonImmutable;

/**
 * Renders a report as a PDF on the shared print layout (`pdf/report.blade.php`): the property name, the title, the
 * dates and a table of the visible columns in layout order, with the total row last when the report has one. The rows
 * come from the server, like the screen.
 */
final class ReportPdf
{
    public function __construct(private SafePdfFactory $pdfFactory) {}

    /**
     * @param  list<ReportRow>  $rows
     * @param  array<string, mixed>  $extra
     */
    public function make(Property $property, ReportKey $key, string $title, string $from, string $to, ReportLayoutData $layout, array $rows, ?ReportTotals $totals, ?string $note = null, string $view = 'pdf.report', array $extra = []): PDF
    {
        $currency = (string) ($property->loadMissing('settings')->settings->currency ?? '');
        $columns = $layout->visibleColumns();

        return $this->pdfFactory->fromView($view, [
            ...$extra,
            'propertyName' => $property->name,
            'title' => $title,
            'dates' => $this->dates($from, $to),
            'note' => $note,
            'currency' => $currency,
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals?->cellsFor($columns),
            'key' => $key,
        ], 'a4', $layout->orientation->value);
    }

    public function filename(ReportKey $key, string $from, string $to): string
    {
        return "{$key->value}-{$from}".($to === $from ? '' : "-{$to}").'.pdf';
    }

    private function dates(string $from, string $to): string
    {
        $start = CarbonImmutable::parse($from)->format('j M Y');

        return $to === $from ? $start : $start.' - '.CarbonImmutable::parse($to)->format('j M Y');
    }
}
