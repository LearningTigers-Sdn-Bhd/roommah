<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Models\Property\Property;
use App\Services\Owners\OwnerForecast;
use App\Services\Owners\OwnerPortalStatements;
use App\Services\Owners\OwnerStatementMonth;
use App\Services\Owners\OwnerStatementPdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class OwnerPortalStatementController extends OwnerPortalController
{
    public function index(Request $request, OwnerPortalStatements $statements): Response
    {
        return Inertia::render('owner/statements', [
            'statements' => $statements->list($this->scope($request)),
            'forecastEnabled' => $this->showAmounts($request),
        ]);
    }

    public function show(Request $request, Property $property, string $month, OwnerPortalStatements $statements): Response
    {
        $found = $statements->find($this->scope($request), OwnerStatementMonth::parse($month));
        abort_if($found === null, 404);

        return Inertia::render('owner/statement', $found);
    }

    public function pdf(Request $request, Property $property, string $month, OwnerPortalStatements $statements, OwnerStatementPdf $pdf): HttpResponse
    {
        $statement = $statements->issuedFor($this->scope($request), OwnerStatementMonth::parse($month));
        abort_if($statement === null, 404);

        return response($pdf->render($statement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="statement-'.$statement->month->format('Y-m').'.pdf"',
        ]);
    }

    /**
     * The forecast follows the property's setting for amounts, as in estatell: with amounts hidden it answers 404.
     */
    public function forecast(Request $request, OwnerForecast $forecast): Response
    {
        abort_unless($this->showAmounts($request), 404);

        $link = $this->link($request);

        return Inertia::render('owner/forecast', [
            'months' => $forecast->for($link->property, $link->unitOwner),
            'currency' => $link->property->settings->currency,
        ]);
    }
}
