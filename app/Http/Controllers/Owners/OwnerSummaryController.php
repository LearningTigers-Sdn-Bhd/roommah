<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Services\Owners\OwnerStatementDirectory;
use App\Services\Owners\OwnerSummary;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerSummaryController extends OwnerPortalController
{
    public function show(Request $request, OwnerStatementDirectory $directory, OwnerSummary $summary): Response
    {
        $currentYear = (int) $this->today($request, $directory)->format('Y');
        $requested = $request->query('year');

        abort_if($requested !== null && (! is_string($requested) || preg_match('/\A[0-9]{4}\z/', $requested) !== 1), 404);

        $year = $requested === null ? $currentYear : (int) $requested;

        abort_if($year < $currentYear - 2 || $year > $currentYear + 1, 404);

        return Inertia::render('owner/summary', [
            'year' => $year,
            'months' => $summary->year($this->scope($request), $year, $this->showAmounts($request)),
            'currentMonth' => $this->today($request, $directory)->format('Y-m'),
            'showAmounts' => $this->showAmounts($request),
        ]);
    }
}
