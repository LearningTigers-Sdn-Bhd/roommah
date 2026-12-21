<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ExportHousekeepingRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Housekeeping\HousekeepingPrintPdf;
use App\Services\Reports\HousekeepingSheet;
use App\Services\Reports\ReportSpreadsheet;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The print sheet and spreadsheet of the housekeeping board. Gated by `housekeeping.view`, not `reports.view`.
 */
final class HousekeepingSheetController extends Controller
{
    public function printSheet(ExportHousekeepingRequest $request, Property $property, HousekeepingPrintPdf $pdf): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return response($pdf->render($property, $viewer, $request->roomIds()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="housekeeping-tasks.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function export(
        ExportHousekeepingRequest $request,
        Property $property,
        HousekeepingSheet $sheet,
        ReportSpreadsheet $spreadsheet,
        HousekeepingDate $date,
    ): StreamedResponse|BinaryFileResponse {
        /** @var User $viewer */
        $viewer = $request->user();
        $format = $request->spreadsheetFormat();

        return $spreadsheet->download(
            $sheet->layout(),
            $sheet->rows($property, $viewer, $request->roomIds()),
            $format,
            null,
            null,
            'housekeeping-'.$date->for($property)->toDateString().'.'.$format->value,
        );
    }
}
