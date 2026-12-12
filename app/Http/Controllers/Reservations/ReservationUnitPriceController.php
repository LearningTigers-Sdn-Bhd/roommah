<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\ChangeNightPrice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\ChangeNightPriceRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\NightPriceChangePreview;
use App\Services\Reservations\PlannedNightPrice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Previews and applies nightly price overrides/corrections behind reservations.change-price.
 */
final class ReservationUnitPriceController extends Controller
{
    public function preview(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        NightPriceChangePreview $preview,
    ): JsonResponse {
        $validated = $request->validate([
            'night_ids' => ['required', 'array', 'min:1', 'max:366'],
            'night_ids.*' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ]);

        $plan = $preview->plan(
            $unit,
            array_values(array_map(intval(...), $validated['night_ids'])),
            (string) $validated['price'],
        );

        return response()->json([
            'refusal' => $plan->refusal,
            'difference' => $plan->difference !== null ? (string) $plan->difference->getAmount() : null,
            'business_date' => $plan->businessDate,
            'charged_nights' => array_values(array_map(
                static fn (PlannedNightPrice $p): string => $p->night->date->toDateString(),
                array_filter($plan->nights, static fn (PlannedNightPrice $p): bool => $p->charged),
            )),
            'scheduled_nights' => array_values(array_map(
                static fn (PlannedNightPrice $p): string => $p->night->date->toDateString(),
                array_filter($plan->nights, static fn (PlannedNightPrice $p): bool => ! $p->charged),
            )),
        ], $plan->isRefused() ? 422 : 200);
    }

    public function update(
        ChangeNightPriceRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        ChangeNightPrice $changeNightPrice,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $result = $changeNightPrice(
            $user,
            $unit,
            array_values(array_map(intval(...), $validated['night_ids'])),
            (string) $validated['price'],
            (string) $validated['reason'],
            $validated['expected_difference'] ?? null,
        );

        if ($result->isRefused()) {
            return back()->withErrors(['form' => (string) $result->refusal]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }
}
