<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Folio\MoveFolioCredit;
use App\Actions\Folio\SplitLine;
use App\Actions\Folio\UndoCreditMove;
use App\Actions\Reservations\CreateRoutingRule;
use App\Actions\Reservations\MoveCharges;
use App\Actions\Reservations\RemoveRoutingRule;
use App\Data\Folio\SplitPartData;
use App\Enums\Catalogues\TransactionCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Folio\MoveFolioCreditRequest;
use App\Http\Requests\Folio\SplitLineRequest;
use App\Http\Requests\Reservations\MoveChargesRequest;
use App\Http\Requests\Reservations\StoreRoutingRuleRequest;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Folio\FolioRefusals;
use App\Services\Reservations\MoveChargesPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Handles routing rules, move-charges preview/execution, line splits, and folio credit moves.
 */
final class ReservationRoutingController extends Controller
{
    public function storeRule(
        StoreRoutingRuleRequest $request,
        Property $property,
        Reservation $reservation,
        CreateRoutingRule $createRule,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $target = Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->findOrFail((int) $validated['target_folio_id']);

        $category = isset($validated['category']) && $validated['category'] !== ''
            ? TransactionCategory::from((string) $validated['category'])
            : null;

        $result = $createRule->manual(
            actor: $user,
            reservation: $reservation,
            targetFolio: $target,
            reservationUnitId: isset($validated['reservation_unit_id']) ? (int) $validated['reservation_unit_id'] : null,
            category: $category,
            transactionCodeId: isset($validated['transaction_code_id']) ? (int) $validated['transaction_code_id'] : null,
        );

        if ($result->isRefused()) {
            return back()->withErrors(['routing_rule' => (string) $result->refusal]);
        }

        return back()->with('status', __('Routing rule added.'));
    }

    public function destroyRule(
        Request $request,
        Property $property,
        Reservation $reservation,
        FolioRoutingRule $rule,
        RemoveRoutingRule $removeRule,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $removeRule($user, $rule);

        if ($result->isRefused()) {
            return back()->withErrors(['routing_rule' => (string) $result->refusal]);
        }

        return back()->with('status', __('Routing rule removed.'));
    }

    public function previewMove(
        MoveChargesRequest $request,
        Property $property,
        Reservation $reservation,
        MoveChargesPreview $preview,
    ): JsonResponse {
        $validated = $request->validated();
        $target = Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->findOrFail((int) $validated['target_folio_id']);
        $lineIds = array_values(array_map(intval(...), $validated['line_ids'] ?? []));

        return response()->json(['preview' => $preview->preview($reservation, $target, $lineIds)]);
    }

    public function moveCharges(
        MoveChargesRequest $request,
        Property $property,
        Reservation $reservation,
        MoveCharges $moveCharges,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $target = Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->findOrFail((int) $validated['target_folio_id']);
        $lineIds = array_values(array_map(intval(...), $validated['line_ids'] ?? []));
        $futureRules = $validated['future_rules'] ?? [];

        $result = $moveCharges($user, $reservation, $target, $lineIds, $futureRules);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Charges moved.'));
    }

    public function splitLine(
        SplitLineRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        SplitLine $splitLine,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $parts = array_values(array_map(
            static fn (array $p): SplitPartData => new SplitPartData((int) $p['folio_id'], (string) $p['amount']),
            $validated['parts'],
        ));

        $result = $splitLine($user, $line, $parts, (string) $validated['reason']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Line split.'));
    }

    public function moveCredit(
        MoveFolioCreditRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        MoveFolioCredit $moveCredit,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $moves = array_values(array_map(
            static fn (array $m): array => ['folio_id' => (int) $m['folio_id'], 'amount' => (string) $m['amount']],
            $validated['moves'],
        ));

        $result = $moveCredit($user, $folio, $moves, $validated['note'] ?? null, (string) $validated['idempotency_key']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Credit moved.'));
    }

    public function undoCreditMove(
        Request $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        UndoCreditMove $undoCreditMove,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $undoCreditMove($user, $line);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Credit move undone.'));
    }
}
