<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Data\Reservations\ReservationListItemData;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Reservations\ReservationCsvExporter;
use App\Services\Reservations\ReservationListFilters;
use App\Services\Reservations\ReservationListQuery;
use App\Support\SafePdfFactory;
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

    public function pdf(
        Request $request,
        Property $property,
        ReservationListFilters $filterParser,
        ReservationCsvExporter $exporter,
        ReservationListQuery $listQuery,
        SafePdfFactory $pdfFactory,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $canViewGuests = $user->can(PermissionEnum::GuestsView->value);
        $filters = $filterParser->fromRequest($property, $request);

        try {
            $exporter->validateRange($filters);
        } catch (ActionRefused $refused) {
            return response()->json([
                'message' => $refused->getMessage(),
                'code' => $refused->errorCode,
            ], $refused->status);
        }

        $items = array_values($listQuery->all($property, $filters, $canViewGuests)
            ->map(static fn (Reservation $r): ReservationListItemData => ReservationListItemData::fromModel($r, $canViewGuests))
            ->all());

        $pdf = $pdfFactory->fromView('pdf.reservation-list', [
            'propertyName' => $property->name,
            'from' => $filters->from ?? '—',
            'to' => $filters->to ?? '—',
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'items' => $items,
        ]);

        return $pdf->stream(sprintf('reservations-%s.pdf', strtolower($property->code)));
    }
}
