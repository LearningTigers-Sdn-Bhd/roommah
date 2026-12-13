<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\CheckInWalkIn;
use App\Data\FrontDesk\WalkInPaymentData;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\StoreWalkInRequest;
use App\Http\Requests\Reservations\BookingInputMapper;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\FrontDesk\WalkInPayment;
use App\Services\Reservations\BookingErrorKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class WalkInController extends Controller
{
    public function payment(
        StoreWalkInRequest $request,
        Property $property,
        BookingInputMapper $mapper,
        WalkInPayment $walkInPayment,
        BookingErrorKeys $errorKeys,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $walkInPayment->preview($user, $property, $request->toBookingData($mapper));

        if (! $result instanceof WalkInPaymentData) {
            return response()->json([
                'errors' => $errorKeys->errors(
                    $result,
                    $request->unitsPerLine($mapper),
                    $user->can(PermissionEnum::RatesOverrideRestrictions->value),
                ),
            ], 422);
        }

        return response()->json(['payment' => $result]);
    }

    public function store(
        StoreWalkInRequest $request,
        Property $property,
        BookingInputMapper $mapper,
        CheckInWalkIn $checkInWalkIn,
        BookingErrorKeys $errorKeys,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $checkInWalkIn(
            $user,
            $property,
            $request->toBookingData($mapper),
            $request->paymentChoice(),
            $request->withoutCard(),
        );

        $fallback = route('reservations.new', ['property' => $property]);

        if ($result->booking !== null) {
            return back(fallback: $fallback)->withErrors(
                $errorKeys->errors(
                    $result->booking,
                    $request->unitsPerLine($mapper),
                    $user->can(PermissionEnum::RatesOverrideRestrictions->value),
                ),
            );
        }

        if ($result->amountChanged) {
            return back(fallback: $fallback)->withErrors([
                'amount_changed' => __('The amount changed. Check the payment and press Check in again.'),
            ]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $result->reservation])
            ->with('status', __('Walk-in checked in.'));
    }
}
