<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\AddUnit;
use App\Actions\Reservations\ChangeUnitParty;
use App\Actions\Reservations\RemoveUnit;
use App\Actions\Reservations\ReservationResult;
use App\Actions\Reservations\WithinCompanyCreditLimit;
use App\Data\Reservations\NewUnitData;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\AddUnitRequest;
use App\Http\Requests\Reservations\ChangeUnitPartyRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\ReservationRefusals;
use App\Services\Reservations\UnitPartyChangePreview;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Handles adding/removing units and previewing/updating unit guest party counts.
 */
final class ReservationUnitController extends Controller
{
    public function store(
        AddUnitRequest $request,
        Property $property,
        Reservation $reservation,
        AddUnit $addUnit,
        WithinCompanyCreditLimit $withinCreditLimit,
        ReservationRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $unit = new NewUnitData(
            roomTypeId: (int) $validated['room_type_id'],
            ratePlanId: (int) $validated['rate_plan_id'],
            arrivalDate: CarbonImmutable::parse((string) $validated['arrival_date']),
            departureDate: CarbonImmutable::parse((string) $validated['departure_date']),
            adults: (int) $validated['adults'],
            childAges: array_values(array_map(intval(...), $validated['child_ages'] ?? [])),
            discountId: isset($validated['discount_id']) ? (int) $validated['discount_id'] : null,
            overrideTotal: $validated['override_total'] ?? null,
            overrideReason: $validated['override_reason'] ?? null,
            restrictionOverrideReason: $validated['restriction_override_reason'] ?? null,
        );

        $result = $withinCreditLimit(
            $user,
            $reservation,
            $validated['credit_override_reason'] ?? null,
            'unit_added',
            static fn (): ReservationResult => $addUnit($user, $reservation, $unit),
        );

        if (is_string($result)) {
            return back()->withErrors($refusals->errors($result, null, false));
        }

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors(
                (string) $result->refusal,
                $result->date,
                $user->can(PermissionEnum::RatesOverrideRestrictions->value),
            ));
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function destroy(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        RemoveUnit $removeUnit,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $removeUnit($user, $unit);
        } catch (ActionRefused $refused) {
            return back()->withErrors(['form' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function previewParty(
        ChangeUnitPartyRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UnitPartyChangePreview $preview,
    ): JsonResponse {
        $validated = $request->validated();
        $plan = $preview->plan(
            $unit,
            (int) $validated['adults'],
            array_values(array_map(intval(...), $validated['child_ages'] ?? [])),
        );

        return response()->json([
            'before' => $plan->before,
            'after' => $plan->after,
            'refusal' => $plan->refusal,
        ], $plan->isRefused() ? 422 : 200);
    }

    public function updateParty(
        ChangeUnitPartyRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        ChangeUnitParty $changeParty,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        try {
            $changeParty(
                $user,
                $unit,
                (int) $validated['adults'],
                array_values(array_map(intval(...), $validated['child_ages'] ?? [])),
                $validated['expected_after'] ?? null,
            );
        } catch (ActionRefused $refused) {
            return back()->withErrors(['form' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }
}
