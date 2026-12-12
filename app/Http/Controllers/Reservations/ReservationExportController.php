<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reservations\ReservationCsvExporter;
use App\Services\Reservations\ReservationListFilters;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exports filtered reservations using the exact same filter/query/money definitions as the list.
 */
final class ReservationExportController extends Controller
{
    public function csv(
        Request $request,
        Property $property,
        ReservationListFilters $filterParser,
        ReservationCsvExporter $exporter,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $filters = $filterParser->fromRequest($property, $request);

        try {
            return $exporter->download($property, $filters, $user->can(PermissionEnum::GuestsView->value));
        } catch (ActionRefused $refused) {
            return response()->json([
                'message' => $refused->getMessage(),
                'code' => $refused->errorCode,
            ], $refused->status);
        }
    }
}
