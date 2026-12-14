<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\StatementRangeRequest;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\CityLedger\AgingReport;
use App\Support\SpreadsheetCell;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The aging report and its CSV export, as at the business date or a validated date.
 */
final class AgingController extends Controller
{
    public function show(StatementRangeRequest $request, Property $property, AgingReport $agingReport, PropertyBusinessDate $businessDate): Response
    {
        $asAt = $request->asAtDate($businessDate->date($property));

        return Inertia::render('city-ledger/aging', [
            'report' => $agingReport->build($property, $asAt),
            'businessDate' => $businessDate->date($property)->toDateString(),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function csv(StatementRangeRequest $request, Property $property, AgingReport $agingReport, PropertyBusinessDate $businessDate): StreamedResponse
    {
        $report = $agingReport->build($property, $request->asAtDate($businessDate->date($property)));

        return response()->streamDownload(static function () use ($report): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, ['Company', 'Current', '1-30', '31-60', '61-90', 'Over 90', 'Credit', 'Total']);

            foreach ([...$report->rows, $report->totals] as $row) {
                fputcsv($out, array_map(SpreadsheetCell::safe(...), [
                    $row->companyName,
                    $row->current,
                    $row->days1to30,
                    $row->days31to60,
                    $row->days61to90,
                    $row->over90,
                    $row->credit,
                    $row->total,
                ]));
            }

            fclose($out);
        }, 'aging-'.$report->asAt.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
