<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\UpdateReservationCompany;
use App\Actions\Reservations\UpdateReservationRemarks;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\UpdateReservationCompanyRequest;
use App\Http\Requests\Reservations\UpdateReservationRemarksRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Updates reservation-level remarks and company linking.
 */
final class ReservationDetailsController extends Controller
{
    public function updateRemarks(
        UpdateReservationRemarksRequest $request,
        Property $property,
        Reservation $reservation,
        UpdateReservationRemarks $updateRemarks,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $updateRemarks($user, $reservation, $request->validated('remarks'));
        } catch (ActionRefused $refused) {
            return back()->withErrors(['form' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function updateCompany(
        UpdateReservationCompanyRequest $request,
        Property $property,
        Reservation $reservation,
        UpdateReservationCompany $updateCompany,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        try {
            $updateCompany(
                $user,
                $reservation,
                isset($validated['company_id']) ? (int) $validated['company_id'] : null,
                CollectedTaxesPayer::tryFrom((string) ($validated['collected_taxes_payer'] ?? '')),
                isset($validated['credit_override_reason']) ? (string) $validated['credit_override_reason'] : null,
            );
        } catch (ActionRefused $refused) {
            return back()->withErrors(['company_id' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }
}
