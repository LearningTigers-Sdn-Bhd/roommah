<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Folio\EditLine;
use App\Actions\Reservations\ChangeOpeningBalance;
use App\Actions\Reservations\PostManualBatch;
use App\Actions\Reservations\PostOpeningBalance;
use App\Data\Reservations\ManualRowData;
use App\Enums\Folio\ManualRowType;
use App\Enums\Payments\PaymentPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Folio\ChangeOpeningBalanceRequest;
use App\Http\Requests\Folio\EditLineRequest;
use App\Http\Requests\Reservations\ManualFolioBatchRequest;
use App\Http\Requests\Reservations\StoreOpeningBalanceRequest;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\EditLinePreview;
use App\Services\Folio\FolioRefusals;
use App\Services\Reservations\ManualFolioPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * Handles Manual Folio batch preview/post and one-amount opening balance posting/correction.
 */
final class ReservationManualFolioController extends Controller
{
    public function preview(
        ManualFolioBatchRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        ManualFolioPreview $preview,
    ): JsonResponse {
        $rows = $this->mapRows($request->validated()['rows']);

        return response()->json(['preview' => $preview->preview($property, $reservation, $folio, $rows)]);
    }

    public function store(
        ManualFolioBatchRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        PostManualBatch $postManualBatch,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $rows = $this->mapRows($validated['rows']);
        $key = filled($validated['idempotency_key'] ?? null) ? (string) $validated['idempotency_key'] : (string) Str::uuid();

        $result = $postManualBatch(
            actor: $user,
            reservation: $reservation,
            folio: $folio,
            reason: (string) ($validated['reason'] ?? ''),
            rows: $rows,
            idempotencyKey: $key,
            expectedFingerprint: $validated['expected_fingerprint'] ?? null,
        );

        if ($result->isRefused()) {
            return back()->withErrors(['manual_batch' => $result->message ?? (string) $result->refusal]);
        }

        return back()->with('status', __('Manual folio batch posted.'));
    }

    public function showLineEdit(
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        EditLinePreview $preview,
    ): JsonResponse {
        return response()->json(['line' => $preview->fields($folio, $line)]);
    }

    public function previewLineEdit(
        EditLineRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        EditLinePreview $preview,
    ): JsonResponse {
        return response()->json(['preview' => $preview->preview($folio, $line, $request->edit())]);
    }

    public function editLine(
        EditLineRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        EditLine $edit,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $edit($user, $line, $request->edit(), (string) $request->validated('reason'), (string) $request->validated('idempotency_key'));

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Charge corrected.'));
    }

    public function storeOpeningBalance(
        StoreOpeningBalanceRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        PostOpeningBalance $postOpeningBalance,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $postOpeningBalance($user, $unit, (string) $validated['amount'], $validated['legacy_number'] ?? null);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Opening balance posted.'));
    }

    public function changeOpeningBalance(
        ChangeOpeningBalanceRequest $request,
        Property $property,
        Reservation $reservation,
        Folio $folio,
        FolioLine $line,
        ChangeOpeningBalance $changeOpeningBalance,
        FolioRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $result = $changeOpeningBalance($user, $line, (string) $validated['amount'], (string) $validated['reason']);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal, $result->message));
        }

        return back()->with('status', __('Opening balance updated.'));
    }

    /**
     * @param  list<array<string, mixed>>  $rawRows
     * @return list<ManualRowData>
     */
    private function mapRows(array $rawRows): array
    {
        return array_map(static fn (array $r): ManualRowData => new ManualRowData(
            key: (string) $r['key'],
            type: ManualRowType::from((string) $r['type']),
            folioId: (int) $r['folio_id'],
            serviceDate: (string) $r['service_date'],
            amount: (string) $r['amount'],
            chargeItemId: isset($r['charge_item_id']) ? (int) $r['charge_item_id'] : null,
            unitId: isset($r['unit_id']) ? (int) $r['unit_id'] : null,
            description: isset($r['description']) ? (string) $r['description'] : null,
            quantity: isset($r['quantity']) ? (int) $r['quantity'] : 1,
            taxIds: isset($r['tax_ids']) && is_array($r['tax_ids']) ? array_values(array_map(intval(...), $r['tax_ids'])) : null,
            paymentMethodId: isset($r['payment_method_id']) ? (int) $r['payment_method_id'] : null,
            purpose: isset($r['purpose']) && $r['purpose'] !== '' ? PaymentPurpose::from((string) $r['purpose']) : null,
            reference: isset($r['reference']) ? (string) $r['reference'] : null,
            paymentId: isset($r['payment_id']) ? (int) $r['payment_id'] : null,
            notes: isset($r['notes']) ? (string) $r['notes'] : null,
        ), $rawRows);
    }
}
