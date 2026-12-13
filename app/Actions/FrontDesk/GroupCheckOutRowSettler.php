<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\TransferLines;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundFolioCredit;
use App\Actions\Payments\RefundHeldPayment;
use App\Data\FrontDesk\GroupCheckOutResult;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\CheckOutRefundPool;
use App\Services\FrontDesk\CheckOutSettlement;
use App\Services\FrontDesk\GroupCheckOutClassifier;
use App\Services\FrontDesk\GroupCheckOutReplay;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Settles a single unit row inside CheckOutGroup's transaction: individual collect,
 * individual refund, or move charges to the open Master folio (refunding held payments if any).
 */
final class GroupCheckOutRowSettler
{
    public function __construct(
        private CheckOutSettlement $checkOutSettlement,
        private CheckOutRefundPool $refundPool,
        private GroupCheckOutClassifier $classifier,
        private GroupCheckOutReplay $replay,
        private RecordPayment $recordPayment,
        private RefundFolioCredit $refundFolioCredit,
        private RefundHeldPayment $refundHeldPayment,
        private TransferLines $transferLines,
    ) {}

    /**
     * @return array{paymentIds: list<int>, collected: BigDecimal, refunded: BigDecimal, moved: BigDecimal, replayed: bool}
     */
    public function settle(User $actor, Reservation $reservation, ReservationUnit $unit, GroupCheckOutRow $row, ?Folio $master): array
    {
        if ($row->collect !== null) {
            return $this->collect($actor, $reservation, $unit, $row);
        }

        if ($row->refundAmount !== null) {
            return $this->refund($actor, $reservation, $unit, $row);
        }

        if ($row->addToMaster) {
            return $this->moveToMaster($actor, $reservation, $unit, $row, $master);
        }

        return $this->outcome();
    }

    public function validatePaymentMethod(int $propertyId, int $methodId, ?string $reference, ?int $unitId): PaymentMethod
    {
        $method = PaymentMethod::query()
            ->where('property_id', $propertyId)
            ->active()
            ->whereNotIn('type', [PaymentMethodType::OtaCollected->value, PaymentMethodType::DirectBill->value, PaymentMethodType::Online->value])
            ->find($methodId);

        if ($method === null) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_PAYMENT_METHOD_INVALID, $unitId));
        }

        if ($method->requires_reference && trim((string) $reference) === '') {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_REFERENCE_REQUIRED, $unitId));
        }

        return $method;
    }

    /**
     * @return array{paymentIds: list<int>, collected: BigDecimal, refunded: BigDecimal, moved: BigDecimal, replayed: bool}
     */
    private function collect(User $actor, Reservation $reservation, ReservationUnit $unit, GroupCheckOutRow $row): array
    {
        if (! $actor->can(PermissionEnum::PaymentRecord->value)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNAUTHORIZED, $unit->id));
        }

        $collect = $row->collect;
        assert($collect !== null);

        $this->validatePaymentMethod($reservation->property_id, $collect->paymentMethodId, $collect->reference, $unit->id);

        $folios = $this->checkOutSettlement->folios($unit);
        $openFolio = $folios->first(static fn (Folio $f): bool => $f->status === FolioStatus::Open);
        $expected = BigDecimal::of($collect->amount);
        $scopedKey = GroupCheckOutReplay::paymentScopeKey($reservation->property_id, $reservation->id, $unit->id, $collect->idempotencyKey);

        $replay = $this->replay->verifyPaymentKey($reservation, $openFolio ?? $folios->first(), $scopedKey, $collect->idempotencyKey, $expected, $collect->paymentMethodId);

        if ($replay['status'] === 'conflict') {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_IDEMPOTENCY_CONFLICT, $unit->id));
        }

        if ($replay['status'] === 'replay' && $replay['payment'] !== null) {
            return $this->outcome([$replay['payment']->id], collected: $expected, replayed: true);
        }

        if ($openFolio === null) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_FOLIO_CLOSED, $unit->id));
        }

        $balance = $this->checkOutSettlement->balance($folios);

        if (! $balance->isPositive() || ! $balance->isEqualTo($expected)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_STALE_AMOUNT, $unit->id));
        }

        $result = ($this->recordPayment)(
            actor: $actor,
            reservation: $reservation,
            folio: $openFolio,
            unit: null,
            data: new NewPaymentData(
                paymentMethodId: $collect->paymentMethodId,
                purpose: PaymentPurpose::Settlement,
                amount: (string) $expected->toScale(2),
                reference: $collect->reference,
                idempotencyKey: $scopedKey,
                notes: $collect->notes,
            ),
        );

        if ($result->isRefused() || $result->payment === null) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_PAYMENT_FAILED, $unit->id, $result->message));
        }

        return $this->outcome([$result->payment->id], collected: $expected, replayed: $result->replayed);
    }

    /**
     * @return array{paymentIds: list<int>, collected: BigDecimal, refunded: BigDecimal, moved: BigDecimal, replayed: bool}
     */
    private function refund(User $actor, Reservation $reservation, ReservationUnit $unit, GroupCheckOutRow $row): array
    {
        if (! $actor->can(PermissionEnum::PaymentRefund->value)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNAUTHORIZED, $unit->id));
        }

        $folios = $this->checkOutSettlement->folios($unit);
        $openFolio = $folios->first(static fn (Folio $f): bool => $f->status === FolioStatus::Open);
        $targetFolio = $openFolio ?? $folios->first();

        if ($targetFolio === null) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_REFUND_FAILED, $unit->id));
        }

        $expected = BigDecimal::of((string) $row->refundAmount);
        $rawKey = $row->refundKey ?? '';
        $scopedKey = GroupCheckOutReplay::refundScopeKey($reservation->property_id, $reservation->id, $unit->id, $rawKey);
        /** @var list<int> $allPaymentIds */
        $allPaymentIds = array_values(array_map(intval(...), Payment::query()
            ->where('property_id', $reservation->property_id)
            ->where('folio_id', $targetFolio->id)
            ->whereNull('refund_of_id')
            ->pluck('id')
            ->all()));

        $replay = $this->replay->verifyRefundKey($reservation, $targetFolio, $scopedKey, $rawKey, $allPaymentIds, $expected);

        if ($replay['status'] === 'conflict') {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_IDEMPOTENCY_CONFLICT, $unit->id));
        }

        if ($replay['status'] === 'replay') {
            return $this->outcome(refunded: $replay['refundedTotal'], replayed: true);
        }

        if ($openFolio === null) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_FOLIO_CLOSED, $unit->id));
        }

        $balance = $this->checkOutSettlement->balance($folios);
        $credit = $balance->isNegative() ? $balance->negated() : BigDecimal::zero();

        if (! $credit->isPositive() || ! $credit->isEqualTo($expected)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_STALE_AMOUNT, $unit->id));
        }

        $result = ($this->refundFolioCredit)($actor, $openFolio, (string) $expected->toScale(2), null, (string) __('Group check-out refund'), $scopedKey);

        if ($result->isRefused()) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_REFUND_FAILED, $unit->id, $result->message));
        }

        return $this->outcome(refunded: $expected, replayed: $result->replayed);
    }

    /**
     * @return array{paymentIds: list<int>, collected: BigDecimal, refunded: BigDecimal, moved: BigDecimal, replayed: bool}
     */
    private function moveToMaster(User $actor, Reservation $reservation, ReservationUnit $unit, GroupCheckOutRow $row, ?Folio $master): array
    {
        if (! $actor->can(PermissionEnum::FolioTransfer->value)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNAUTHORIZED, $unit->id));
        }

        if ($master === null || $master->status !== FolioStatus::Open) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_NO_OPEN_MASTER, $unit->id));
        }

        $folios = $this->checkOutSettlement->folios($unit);
        $held = $this->refundPool->heldPayments($folios);

        if ($held->isNotEmpty() && ! $actor->can(PermissionEnum::PaymentRefund->value)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNAUTHORIZED, $unit->id));
        }

        $refunded = $this->refundHeldPayments($actor, $reservation, $unit, $held, $row->moveRefundKey ?? 'move-'.$unit->id);
        $lines = $this->checkOutSettlement->movableLines($folios);
        $moved = BigDecimal::zero();

        if ($lines->isNotEmpty()) {
            $moved = $this->classifier->movableTotal($folios);
            $transfer = ($this->transferLines)($actor, array_values($lines->all()), $master);

            if ($transfer->isRefused()) {
                throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_TRANSFER_FAILED, $unit->id, $transfer->refusal));
            }
        }

        return $this->outcome(refunded: $refunded, moved: $moved);
    }

    /**
     * @param  list<int>  $paymentIds
     * @return array{paymentIds: list<int>, collected: BigDecimal, refunded: BigDecimal, moved: BigDecimal, replayed: bool}
     */
    private function outcome(
        array $paymentIds = [],
        ?BigDecimal $collected = null,
        ?BigDecimal $refunded = null,
        ?BigDecimal $moved = null,
        bool $replayed = false,
    ): array {
        return [
            'paymentIds' => $paymentIds,
            'collected' => $collected ?? BigDecimal::zero(),
            'refunded' => $refunded ?? BigDecimal::zero(),
            'moved' => $moved ?? BigDecimal::zero(),
            'replayed' => $replayed,
        ];
    }

    /**
     * @param  Collection<int, Payment>  $held
     */
    private function refundHeldPayments(User $actor, Reservation $reservation, ReservationUnit $unit, Collection $held, string $rawKey): BigDecimal
    {
        $refunded = BigDecimal::zero();

        foreach ($held as $payment) {
            $available = $this->refundPool->refundable($payment);

            if (! $available->isPositive()) {
                continue;
            }

            $key = GroupCheckOutReplay::moveRefundScopeKey($reservation->property_id, $reservation->id, $unit->id, $rawKey, $payment->id);
            $result = ($this->refundHeldPayment)($actor, $payment, (string) $available->toScale(2), null, $key, null, (string) __('Refund held payment on move to Master'));

            if ($result->isRefused()) {
                throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_REFUND_FAILED, $unit->id, $result->message));
            }

            $refunded = $refunded->plus($available);
        }

        return $refunded;
    }
}
