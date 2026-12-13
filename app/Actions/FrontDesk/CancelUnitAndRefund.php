<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Payments\RefundHeldPayment;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\CheckOutRefundPool;
use App\Services\FrontDesk\CheckOutSettlement;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cancels one unit and refunds any remaining eligible credit on its unit folio atomically.
 * A refund failure rolls back the cancellation completely.
 */
final class CancelUnitAndRefund
{
    public function __construct(
        private CancelUnit $cancelUnit,
        private CheckOutSettlement $settlement,
        private CheckOutRefundPool $refundPool,
        private RefundHeldPayment $refundHeldPayment,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        bool $canRefund,
        bool $doNotCharge = false,
        ?string $reason = null,
        ?string $expectedFee = null,
        bool $removeAddOns = false,
        ?string $refundAmount = null,
        ?string $idempotencyKey = null,
    ): UnitStayResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $canRefund, $doNotCharge, $reason, $expectedFee, $removeAddOns, $refundAmount, $idempotencyKey): UnitStayResult {
                $result = ($this->cancelUnit)($actor, $unit, $doNotCharge, $reason, $expectedFee, $removeAddOns);

                if ($result->isRefused()) {
                    throw new UnitStayRefused($result);
                }

                if ($canRefund && $refundAmount !== null && BigDecimal::of($refundAmount)->isPositive()) {
                    $folios = $this->settlement->folios($unit);
                    $balance = $this->settlement->balance($folios);
                    $credit = $balance->isNegative() ? $balance->negated() : BigDecimal::zero();
                    $pool = $this->refundPool->refundPool($folios);
                    $refundable = $pool->reduce(
                        fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($this->refundPool->refundable($payment)),
                        BigDecimal::zero(),
                    );
                    $left = BigDecimal::of($refundAmount);

                    if ($left->isGreaterThan($credit) || $left->isGreaterThan($refundable)) {
                        throw new UnitStayRefused(UnitStayResult::refused('refund_exceeds_payment'));
                    }

                    $key = $idempotencyKey ?? (string) Str::uuid();

                    foreach ($pool as $payment) {
                        if ($left->isZero()) {
                            break;
                        }

                        $avail = $this->refundPool->refundable($payment);
                        $part = $left->isLessThan($avail) ? $left : $avail;
                        $refunded = ($this->refundHeldPayment)($actor, $payment, (string) $part->toScale(2), null, $key.':'.$payment->id, reason: $reason);

                        if ($refunded->isRefused()) {
                            throw new UnitStayRefused(UnitStayResult::refused((string) $refunded->refusal));
                        }

                        $left = $left->minus($part);
                    }
                }

                return $result;
            });
        } catch (UnitStayRefused $refused) {
            return $refused->result;
        }
    }
}
