<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\TransferLines;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundHeldPayment;
use App\Data\FrontDesk\GroupCheckOutResult;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\FrontDesk\OnePaymentData;
use App\Data\Payments\NewPaymentData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Staff\PermissionEnum;
use App\Models\Folio\Folio;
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
 * Executes pooled one-payment-for-all settlement inside CheckOutGroup's transaction:
 * validates payer membership, exact pooled amount under lock, moves non-payer charges to the
 * payer folio, refunds held payments on non-payer units if any, and records exactly one payment.
 */
final class GroupCheckOutOnePayment
{
    public function __construct(
        private CheckOutSettlement $checkOutSettlement,
        private CheckOutRefundPool $refundPool,
        private GroupCheckOutClassifier $classifier,
        private GroupCheckOutReplay $replay,
        private GroupCheckOutRowSettler $rowSettler,
        private RecordPayment $recordPayment,
        private RefundHeldPayment $refundHeldPayment,
        private TransferLines $transferLines,
    ) {}

    /**
     * @param  list<GroupCheckOutRow>  $collectRows
     * @param  Collection<int, ReservationUnit>  $units
     * @return array{paymentIds: list<int>, collected: BigDecimal, refunded: BigDecimal, replayed: bool}
     */
    public function execute(
        User $actor,
        Reservation $reservation,
        array $collectRows,
        Collection $units,
        OnePaymentData $onePayment,
    ): array {
        if (! $actor->can(PermissionEnum::PaymentRecord->value)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNAUTHORIZED));
        }

        $collectIds = array_map(static fn (GroupCheckOutRow $r): int => $r->unitId, $collectRows);

        if (! in_array($onePayment->payerUnitId, $collectIds, true)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_WRONG_PAYER, $onePayment->payerUnitId));
        }

        $this->rowSettler->validatePaymentMethod(
            $reservation->property_id,
            $onePayment->paymentMethodId,
            $onePayment->reference,
            $onePayment->payerUnitId,
        );

        /** @var ReservationUnit $payerUnit */
        $payerUnit = $units->get($onePayment->payerUnitId);
        $payerFolios = $this->checkOutSettlement->folios($payerUnit);
        $payerFolio = $payerFolios->first(static fn (Folio $f): bool => $f->status === FolioStatus::Open);
        $expected = BigDecimal::of($onePayment->amount);
        $scopedKey = GroupCheckOutReplay::onePaymentScopeKey($reservation->property_id, $reservation->id, $payerUnit->id, $onePayment->idempotencyKey);

        $replay = $this->replay->verifyPaymentKey($reservation, $payerFolio ?? $payerFolios->first(), $scopedKey, $onePayment->idempotencyKey, $expected, $onePayment->paymentMethodId);

        if ($replay['status'] === 'conflict') {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_IDEMPOTENCY_CONFLICT, $payerUnit->id));
        }

        if ($replay['status'] === 'replay' && $replay['payment'] !== null) {
            return [
                'paymentIds' => [$replay['payment']->id],
                'collected' => $expected,
                'refunded' => BigDecimal::zero(),
                'replayed' => true,
            ];
        }

        if ($payerFolio === null) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_FOLIO_CLOSED, $payerUnit->id));
        }

        $otherRows = array_values(array_filter($collectRows, static fn (GroupCheckOutRow $r): bool => $r->unitId !== $payerUnit->id));

        if ($otherRows !== [] && ! $actor->can(PermissionEnum::FolioTransfer->value)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNAUTHORIZED));
        }

        // Recalculate exact pooled amount under lock before mutating anything.
        $pool = $this->checkOutSettlement->balance($payerFolios);

        foreach ($otherRows as $otherRow) {
            /** @var ReservationUnit $otherUnit */
            $otherUnit = $units->get($otherRow->unitId);
            $otherFolios = $this->checkOutSettlement->folios($otherUnit);

            if ($otherFolios->first(static fn (Folio $f): bool => $f->status === FolioStatus::Open) === null) {
                throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_FOLIO_CLOSED, $otherUnit->id));
            }

            $pool = $pool->plus($this->classifier->movableTotal($otherFolios));
        }

        if (! $pool->isPositive() || ! $pool->isEqualTo($expected)) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_STALE_AMOUNT));
        }

        $refunded = BigDecimal::zero();

        foreach ($otherRows as $otherRow) {
            /** @var ReservationUnit $otherUnit */
            $otherUnit = $units->get($otherRow->unitId);
            $otherFolios = $this->checkOutSettlement->folios($otherUnit);
            $held = $this->refundPool->heldPayments($otherFolios);

            if ($held->isNotEmpty() && ! $actor->can(PermissionEnum::PaymentRefund->value)) {
                throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNAUTHORIZED, $otherUnit->id));
            }

            foreach ($held as $payment) {
                $avail = $this->refundPool->refundable($payment);

                if (! $avail->isPositive()) {
                    continue;
                }

                $rKey = GroupCheckOutReplay::moveRefundScopeKey($reservation->property_id, $reservation->id, $otherUnit->id, $onePayment->idempotencyKey, $payment->id);
                $res = ($this->refundHeldPayment)($actor, $payment, (string) $avail->toScale(2), null, $rKey, null, (string) __('Refund held payment on pooled group payment'));

                if ($res->isRefused()) {
                    throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_REFUND_FAILED, $otherUnit->id, $res->message));
                }

                $refunded = $refunded->plus($avail);
            }

            $movable = $this->checkOutSettlement->movableLines($otherFolios);

            if ($movable->isNotEmpty()) {
                $transfer = ($this->transferLines)($actor, array_values($movable->all()), $payerFolio);

                if ($transfer->isRefused()) {
                    throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_TRANSFER_FAILED, $otherUnit->id, $transfer->refusal));
                }
            }
        }

        $payment = ($this->recordPayment)(
            actor: $actor,
            reservation: $reservation,
            folio: $payerFolio,
            unit: null,
            data: new NewPaymentData(
                paymentMethodId: $onePayment->paymentMethodId,
                purpose: PaymentPurpose::Settlement,
                amount: (string) $expected->toScale(2),
                reference: $onePayment->reference,
                idempotencyKey: $scopedKey,
                notes: $onePayment->notes,
            ),
        );

        if ($payment->isRefused() || $payment->payment === null) {
            throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_PAYMENT_FAILED, $payerUnit->id, $payment->message));
        }

        return [
            'paymentIds' => [$payment->payment->id],
            'collected' => $expected,
            'refunded' => $refunded,
            'replayed' => $payment->replayed,
        ];
    }
}
