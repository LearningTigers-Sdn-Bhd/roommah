<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Http\Controllers\Controller;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Services\Owners\OwnerStatementMonth;
use App\Services\Owners\OwnerStatementPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class OwnerStatementPdfController extends Controller
{
    public function __invoke(Request $request, Property $property, UnitOwner $unitOwner, string $month, OwnerStatementPdf $pdf): Response
    {
        $date = OwnerStatementMonth::parse($month);
        abort_if($date === null, 404);

        $revision = $request->query('revision');
        abort_if($revision !== null && (! is_string($revision) || preg_match('/\A[1-9][0-9]{0,4}\z/', $revision) !== 1), 404);

        $statement = OwnerStatement::query()
            ->where('property_id', $property->id)
            ->where('unit_owner_id', $unitOwner->id)
            ->forMonth($date)
            ->when($revision !== null, fn ($query) => $query->where('revision', (int) $revision), fn ($query) => $query->issued())
            ->first();
        abort_if($statement === null, 404);

        return response($pdf->render($statement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="owner-statement-'.$date->format('Y-m').'-r'.$statement->revision.'.pdf"',
        ]);
    }
}
