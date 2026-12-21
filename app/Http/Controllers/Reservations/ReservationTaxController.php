<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Folio\AddLineTax;
use App\Actions\Folio\RecalculateLineTax;
use App\Actions\Folio\RemoveLineTax;
use App\Actions\Reservations\RemoveUnitTaxWaiver;
use App\Actions\Reservations\WaiveGroupTax;
use App\Actions\Reservations\WaiveUnitTax;
use App\Enums\Reservations\TaxWaiverReason;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Folio\AddLineTaxRequest;
use App\Http\Requests\Folio\RecalculateLineTaxRequest;
use App\Http\Requests\Folio\RemoveLineTaxRequest;
use App\Http\Requests\Reservations\WaiveGroupTaxRequest;
use App\Http\Requests\Reservations\WaiveUnitTaxRequest;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\FolioRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Handles unit tax waivers and posted-line tax additions, removals, and recalculations.
 */
final class ReservationTaxController extends Controller
{
    public function waiveUnitTax(
        WaiveUnitTaxRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        WaiveUnitTax $waiveUnitTax,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $taxIds = array_values(array_map(intval(...), $validated['tax_ids']));

        $result = $waiveUnitTax(
            actor: $user,
            unit: $unit,
            taxIds: $taxIds,
            reason: TaxWaiverReason::from((string) $validated['reason']),
            paidTo: $validated['paid_to'] ?? null,
            reference: (string) $validated['reference'],
        );

        if ($result->isRefused()) {
            return back()->withErrors(['tax_ids' => $refusals->message((string) $result->refusal)]);
        }

        return back()->with('status', __('Tax waived.'));
    }

    public function waiveGroupTax(WaiveGroupTaxRequest $request, Property $property, Reservation $reservation, WaiveGroupTax $waive, FolioRefusals $refusals): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        try {
            $waive($user, $reservation, array_values(array_map(intval(...), $data['unit_ids'])), (int) $data['tax_id'],
                TaxWaiverReason::from((string) $data['reason']), $data['paid_to'] ?? null, (string) $data['reference']);
        } catch (ActionRefused $refused) {
            return back()->withErrors(['tax_id' => $refusals->message($refused->errorCode)]);
        }

        return back()->with('status', __('Tax waived.'));
    }

    public function removeUnitTaxWaiver(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        Tax $tax,
        RemoveUnitTaxWaiver $removeWaiver,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $removeWaiver($user, $unit, $tax->id);

        if ($result->isRefused()) {
            return back()->withErrors(['tax_id' => $refusals->message((string) $result->refusal)]);
        }

        return back()->with('status', __('Tax waiver removed.'));
    }

    public function addLineTax(
        AddLineTaxRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        AddLineTax $addLineTax,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $taxIds = array_values(array_map(intval(...), $validated['tax_ids']));
        $result = $addLineTax($user, $line, $taxIds, (string) $validated['reason']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Tax added to line.'));
    }

    public function removeLineTax(
        RemoveLineTaxRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        RemoveLineTax $removeLineTax,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $taxLineIds = array_values(array_map(intval(...), $validated['tax_line_ids']));
        $result = $removeLineTax($user, $line, $taxLineIds, (string) $validated['reason']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Tax removed from line.'));
    }

    public function recalculateLineTax(
        RecalculateLineTaxRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        RecalculateLineTax $recalculateLineTax,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $recalculateLineTax($user, $line, (string) $validated['reason']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Line taxes recalculated.'));
    }
}
