<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Folio\ApplyDiscount;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\RemoveDiscount;
use App\Actions\Folio\ReverseLine;
use App\Data\Folio\FolioTabData;
use App\Data\Folio\NewChargeData;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Folio\QuoteFolioDiscountRequest;
use App\Http\Requests\Folio\StoreFolioChargeRequest;
use App\Http\Requests\Folio\StoreFolioDiscountRequest;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\DiscountQuote;
use App\Services\Folio\FolioRefusals;
use App\Services\Payments\AvailablePaymentMethod;
use App\Services\Reservations\FolioStatement;
use App\Services\Reservations\ReservationOverview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves the reservation Folio tab and handles manual charge posting, reversals, and discounts.
 */
final class ReservationFolioController extends Controller
{
    public function show(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationOverview $overview,
        FolioStatement $statement,
        AvailablePaymentMethod $availableMethods,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $canViewGuests = $user->can(PermissionEnum::GuestsView->value);
        $property->loadMissing('settings');
        $built = $overview->build($reservation, $canViewGuests);
        $selected = is_string($request->query('folio')) ? $request->query('folio') : '';

        $result = $statement->build($property, $reservation, $built['units'], $selected, [
            'postCharge' => $user->can(PermissionEnum::FolioPostCharge->value),
            'reverse' => $user->can(PermissionEnum::FolioReverse->value),
            'transfer' => $user->can(PermissionEnum::FolioTransfer->value),
            'discount' => $user->can(PermissionEnum::FolioDiscount->value),
            'close' => $user->can(PermissionEnum::FolioClose->value),
            'reopen' => $user->can(PermissionEnum::FolioReopen->value),
            'recordPayment' => $user->can(PermissionEnum::PaymentRecord->value),
            'refund' => $user->can(PermissionEnum::PaymentRefund->value),
            'printVoucher' => $user->can(PermissionEnum::FolioPrintVoucher->value),
            'changePrice' => $user->can(PermissionEnum::ReservationsChangePrice->value),
            'viewGuests' => $canViewGuests,
            'manual' => $user->can(PermissionEnum::FolioManual->value),
            'invoice' => $user->can(PermissionEnum::CityLedgerInvoice->value),
            'company' => $user->can(PermissionEnum::CompanyView->value),
        ], $built['projection']);

        $chargeItems = array_values(ChargeItem::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'default_amount', 'allow_override'])
            ->map(static fn (ChargeItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'default_amount' => $item->default_amount !== null ? (string) $item->default_amount : null,
                'allow_override' => $item->allow_override,
            ])
            ->all());

        $discounts = array_values(Discount::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'value', 'scope', 'allow_override'])
            ->map(static fn (Discount $d): array => [
                'id' => $d->id,
                'name' => $d->name,
                'type' => $d->type->value,
                'value' => $d->value !== null ? (string) $d->value : null,
                'scope' => $d->scope->value,
                'allow_override' => $d->allow_override,
            ])
            ->all());

        return Inertia::render('reservations/folio', new FolioTabData(
            reservationId: $reservation->id,
            reservationReference: $reservation->reference,
            currency: (string) ($property->settings->currency ?? 'MYR'),
            folios: $result['folios'],
            folio: $result['folio'],
            money: $built['money'],
            chargeItems: $chargeItems,
            discounts: $discounts,
            canManageRouting: $user->can(PermissionEnum::FolioTransfer->value),
            paymentMethods: $availableMethods->optionsFor($property),
            paymentPurposes: PaymentPurpose::options(),
        ));
    }

    public function storeCharge(
        StoreFolioChargeRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        PostCharge $postCharge,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $unit = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->findOrFail((int) $validated['reservation_unit_id']);

        $targetFolioId = array_key_exists('target_folio_id', $validated)
            ? ($validated['target_folio_id'] !== null ? (int) $validated['target_folio_id'] : null)
            : $folio->id;

        $result = $postCharge($user, $unit, new NewChargeData(
            chargeItemId: (int) $validated['charge_item_id'],
            transactionCodeId: null,
            description: $validated['description'] ?? null,
            quantity: (int) $validated['quantity'],
            unitAmount: (string) $validated['amount'],
            idempotencyKey: $validated['idempotency_key'] ?? null,
            folioId: $targetFolioId,
            ownFolio: $targetFolioId === null,
            serviceDate: $validated['service_date'] ?? null,
            notes: $validated['notes'] ?? null,
        ));

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Charge posted.'));
    }

    public function storeUnitCharge(
        StoreFolioChargeRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        PostCharge $postCharge,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if ((int) $validated['reservation_unit_id'] !== $unit->id) {
            return back()->withErrors($refusals->errors(PostingResult::REFUSAL_UNIT_NOT_ON_FOLIO));
        }

        $result = $postCharge($user, $unit, new NewChargeData(
            chargeItemId: (int) $validated['charge_item_id'],
            transactionCodeId: null,
            description: $validated['description'] ?? null,
            quantity: (int) $validated['quantity'],
            unitAmount: (string) $validated['amount'],
            idempotencyKey: $validated['idempotency_key'] ?? null,
            folioId: null,
            ownFolio: true,
            serviceDate: $validated['service_date'] ?? null,
            notes: $validated['notes'] ?? null,
        ));

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Charge posted.'));
    }

    public function reverse(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        ReverseLine $reverseLine,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $reverseLine($user, $line);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Line reversed.'));
    }

    public function quoteDiscount(
        QuoteFolioDiscountRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        DiscountQuote $discountQuote,
        CurrentBusinessDate $currentBusinessDate,
        FolioRefusals $refusals,
    ): JsonResponse {
        $businessDate = $currentBusinessDate->date($property);

        if ($businessDate === null) {
            return response()->json(['message' => $refusals->message(PostingResult::REFUSAL_NO_BUSINESS_DATE), 'refusal' => PostingResult::REFUSAL_NO_BUSINESS_DATE], 422);
        }

        $validated = $request->validated();
        $discount = Discount::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->findOrFail((int) $validated['discount_id']);

        $quote = $discountQuote->quote($folio, $discount, $businessDate, $validated['amount'] ?? null);

        return response()->json(['quote' => $quote->toArray()]);
    }

    public function storeDiscount(
        StoreFolioDiscountRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        ApplyDiscount $applyDiscount,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $discount = Discount::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->findOrFail((int) $validated['discount_id']);

        $result = $applyDiscount($user, $folio, $discount, $validated['amount'] ?? null, (string) $validated['fingerprint']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Discount applied.'));
    }

    public function destroyDiscount(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        RemoveDiscount $removeDiscount,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $removeDiscount($user, $line);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Discount removed.'));
    }
}
