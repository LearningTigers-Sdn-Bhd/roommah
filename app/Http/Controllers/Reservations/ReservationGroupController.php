<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\AddGroupAddOn;
use App\Actions\Reservations\ChangeGroupNightPrice;
use App\Actions\Reservations\UpdateReservationGroup;
use App\Data\Reservations\NewAddOnData;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Handles group naming, billing mode routing changes, and all-or-nothing group add-ons/price edits.
 */
final class ReservationGroupController extends Controller
{
    public function update(
        Request $request,
        Property $property,
        Reservation $reservation,
        UpdateReservationGroup $updateGroup,
    ): RedirectResponse {
        $validated = $request->validate([
            'group_name' => ['nullable', 'string', 'max:150'],
            'billing_mode' => ['required', 'string', Rule::enum(BillingMode::class)],
            'collected_taxes_payer' => ['nullable', 'string', Rule::enum(CollectedTaxesPayer::class)],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $updateGroup(
                $user,
                $reservation,
                $validated['group_name'] ?? null,
                BillingMode::from((string) $validated['billing_mode']),
                CollectedTaxesPayer::tryFrom((string) ($validated['collected_taxes_payer'] ?? '')),
            );
        } catch (ActionRefused $refused) {
            return back()->withErrors(['billing_mode' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function addAddOn(
        Request $request,
        Property $property,
        Reservation $reservation,
        AddGroupAddOn $addGroupAddOn,
    ): RedirectResponse {
        $validated = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1', 'max:100'],
            'unit_ids.*' => ['required', 'integer', 'min:1'],
            'charge_item_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'unit_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'service_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $addGroupAddOn(
                $user,
                $reservation,
                array_values(array_map(intval(...), $validated['unit_ids'])),
                new NewAddOnData(
                    chargeItemId: (int) $validated['charge_item_id'],
                    quantity: isset($validated['quantity']) ? (int) $validated['quantity'] : null,
                    unitAmount: $validated['unit_amount'] ?? null,
                    serviceDate: isset($validated['service_date']) ? CarbonImmutable::parse((string) $validated['service_date']) : null,
                ),
            );
        } catch (ActionRefused $refused) {
            abort_if($refused->status === 404, 404);

            return back()->withErrors(['form' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function changePrice(
        Request $request,
        Property $property,
        Reservation $reservation,
        ChangeGroupNightPrice $changeGroupPrice,
    ): RedirectResponse {
        $validated = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1', 'max:100'],
            'unit_ids.*' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $changeGroupPrice(
                $user,
                $reservation,
                array_values(array_map(intval(...), $validated['unit_ids'])),
                (string) $validated['price'],
                (string) $validated['reason'],
            );
        } catch (ActionRefused $refused) {
            abort_if($refused->status === 404, 404);

            return back()->withErrors(['form' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }
}
