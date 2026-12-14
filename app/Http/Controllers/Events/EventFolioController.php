<?php

declare(strict_types=1);

namespace App\Http\Controllers\Events;

use App\Actions\Events\PostEventCharge;
use App\Actions\Folio\ApplyDiscount;
use App\Actions\Folio\RemoveDiscount;
use App\Actions\Folio\ReverseLine;
use App\Data\Folio\NewChargeData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\EventFolioChargeRequest;
use App\Http\Requests\Folio\QuoteFolioDiscountRequest;
use App\Http\Requests\Folio\StoreFolioDiscountRequest;
use App\Models\Catalogues\Discount;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\DiscountQuote;
use App\Services\Folio\FolioRefusals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Charges, reversals and discounts on an event folio. The route binds the folio inside its event and property.
 */
final class EventFolioController extends Controller
{
    public function storeCharge(
        EventFolioChargeRequest $request,
        Property $property,
        Event $event,
        Folio $folio,
        PostEventCharge $postEventCharge,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $postEventCharge($user, $event, $folio, new NewChargeData(
            chargeItemId: (int) $validated['charge_item_id'],
            transactionCodeId: null,
            description: $validated['description'] ?? null,
            quantity: (int) $validated['quantity'],
            unitAmount: (string) $validated['amount'],
            idempotencyKey: $validated['idempotency_key'] ?? null,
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
        Event $event,
        Folio $folio,
        FolioLine $line,
        ReverseLine $reverseLine,
        FolioRefusals $refusals,
    ): RedirectResponse {
        abort_unless($line->folio_id === $folio->id, 404);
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
        Event $event,
        Folio $folio,
        DiscountQuote $discountQuote,
        CurrentBusinessDate $currentBusinessDate,
        FolioRefusals $refusals,
    ): JsonResponse {
        $businessDate = $currentBusinessDate->date($property);

        if ($businessDate === null) {
            return response()->json(['message' => $refusals->message('no_business_date'), 'refusal' => 'no_business_date'], 422);
        }

        $validated = $request->validated();
        $discount = $this->discount($property, (int) $validated['discount_id']);

        return response()->json(['quote' => $discountQuote->quote($folio, $discount, $businessDate, $validated['amount'] ?? null)->toArray()]);
    }

    public function storeDiscount(
        StoreFolioDiscountRequest $request,
        Property $property,
        Event $event,
        Folio $folio,
        ApplyDiscount $applyDiscount,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $applyDiscount($user, $folio, $this->discount($property, (int) $validated['discount_id']), $validated['amount'] ?? null, (string) $validated['fingerprint']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Discount applied.'));
    }

    public function destroyDiscount(
        Request $request,
        Property $property,
        Event $event,
        Folio $folio,
        FolioLine $line,
        RemoveDiscount $removeDiscount,
        FolioRefusals $refusals,
    ): RedirectResponse {
        abort_unless($line->folio_id === $folio->id, 404);
        /** @var User $user */
        $user = $request->user();
        $result = $removeDiscount($user, $line);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Discount removed.'));
    }

    private function discount(Property $property, int $id): Discount
    {
        return Discount::query()->where('property_id', $property->id)->where('active', true)->findOrFail($id);
    }
}
