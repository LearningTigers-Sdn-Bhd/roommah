<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\CheckOutGroup;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\CheckOutGroupPreviewRequest;
use App\Http\Requests\FrontDesk\CheckOutGroupReceiptsRequest;
use App\Http\Requests\FrontDesk\CheckOutGroupRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Folio\Contracts\FolioLock;
use App\Services\FrontDesk\GroupCheckOutPreview;
use App\Services\FrontDesk\GroupCheckOutRefusals;
use App\Services\FrontDesk\GroupReceiptPdfBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Thin controller for group check-out page, live preview, atomic execution, and combined receipt PDFs.
 */
final class GroupCheckOutController extends Controller
{
    public function show(
        Request $request,
        Property $property,
        Reservation $reservation,
        GroupCheckOutPreview $preview,
        FolioLock $folioLock,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $data = $preview->forReservation($reservation, $user, folioLock: $folioLock);
        $property->loadMissing('settings');

        return Inertia::render('reservations/check-out', [
            'checkOut' => [
                'reservation_id' => $reservation->id,
                'reference' => $reservation->reference,
                'currency' => $property->settings->currency ?? 'MYR',
                'preview' => $data->toArray(),
                'result' => $request->session()->get("group_check_out.{$user->id}.{$property->id}.{$reservation->id}"),
                'reservation_url' => route('reservations.show', ['property' => $property, 'reservation' => $reservation]),
            ],
            'canWaiveFees' => $user->can(PermissionEnum::FrontDeskWaiveFees->value),
            'canPrintReceipts' => $user->can(PermissionEnum::PaymentRecord->value),
        ]);
    }

    public function preview(
        CheckOutGroupPreviewRequest $request,
        Property $property,
        Reservation $reservation,
        GroupCheckOutPreview $preview,
        FolioLock $folioLock,
    ): JsonResponse {
        $this->assertUnitsBelongToReservation($request, $reservation);

        /** @var User $user */
        $user = $request->user();
        $data = $preview->forReservation(
            $reservation,
            $user,
            $request->hasRows() ? $request->groupRows() : null,
            $request->onePayment(),
            $folioLock,
        );

        return response()->json($data->toArray());
    }

    public function store(
        CheckOutGroupRequest $request,
        Property $property,
        Reservation $reservation,
        CheckOutGroup $checkOutGroup,
        GroupCheckOutRefusals $refusals,
    ): RedirectResponse {
        $this->assertUnitsBelongToReservation($request, $reservation);

        /** @var User $user */
        $user = $request->user();
        $result = $checkOutGroup(
            $user,
            $reservation,
            $request->groupRows(),
            $request->onePayment(),
            $request->settleMaster(),
        );

        $page = route('reservations.check-out', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->errors($result));
        }

        return redirect($page)
            ->with('status', trans_choice(':count room checked out.|:count rooms checked out.', count($result->checkedOutUnitIds)))
            ->with("group_check_out.{$user->id}.{$property->id}.{$reservation->id}", $result->toArray());
    }

    public function receipts(
        CheckOutGroupReceiptsRequest $request,
        Property $property,
        Reservation $reservation,
        GroupReceiptPdfBuilder $pdfBuilder,
    ): HttpResponse {
        $pdf = $pdfBuilder->build($property, $reservation, $request->paymentIds());

        abort_if($pdf === null, 404);

        return $pdf->stream('receipts-'.$reservation->reference.'.pdf');
    }

    private function assertUnitsBelongToReservation(CheckOutGroupRequest $request, Reservation $reservation): void
    {
        $ids = $request->unitIds();

        if ($ids === []) {
            return;
        }

        abort_unless($reservation->units()->whereIn('id', $ids)->count() === count($ids), 404);
    }
}
