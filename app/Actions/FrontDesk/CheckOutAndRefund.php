<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundHeldPayment;
use App\Data\Folio\NewChargeData;
use App\Data\FrontDesk\CheckOutCollectData;
use App\Data\FrontDesk\CheckOutDamageData;
use App\Data\Payments\NewPaymentData;
use App\Enums\Payments\PaymentPurpose;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\CheckOutRefundPool;
use App\Services\FrontDesk\CheckOutSettlement;
use App\Services\FrontDesk\DamageChargeItem;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Atomically posts pending night, optional damage charge, collects balance, refunds credit/deposit,
 * and checks the unit out. Any refusal rolls back every ledger and stay write.
 */
final class CheckOutAndRefund
{
    public function __construct(
        private CheckOutUnit $checkOutUnit,
        private RecordPayment $recordPayment,
        private RefundHeldPayment $refundHeldPayment,
        private CheckOutSettlement $checkOutSettlement,
        private CheckOutRefundPool $refundPool,
        private PostPendingNight $postPendingNight,
        private PostCharge $postCharge,
        private DamageChargeItem $damageChargeItem,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        ?string $refundAmount = null,
        ?CheckOutCollectData $collect = null,
        ?string $idempotencyKey = null,
        ?CheckOutDamageData $damage = null,
        ?string $expectedFingerprint = null,
    ): UnitStayResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $refundAmount, $collect, $idempotencyKey, $damage, $expectedFingerprint): UnitStayResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

                if ($expectedFingerprint !== null && $expectedFingerprint !== '') {
                    $folios = $this->checkOutSettlement->folios($locked);
                    $current = $this->checkOutSettlement->fingerprint($locked, $folios);

                    if (! hash_equals($current, $expectedFingerprint)) {
                        throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_AMOUNT_CHANGED));
                    }
                }

                ($this->postPendingNight)($actor, $locked);

                if ($damage !== null) {
                    $refusal = $this->postDamage($actor, $locked, $damage, $idempotencyKey ?? (string) Str::uuid());

                    if ($refusal !== null) {
                        throw new UnitStayRefused(UnitStayResult::refused($refusal));
                    }
                }

                if ($collect !== null) {
                    $payment = ($this->recordPayment)($actor, $locked->reservation, null, $locked, new NewPaymentData(
                        paymentMethodId: $collect->paymentMethodId,
                        purpose: PaymentPurpose::Settlement,
                        amount: $collect->amount,
                        reference: $collect->reference,
                        idempotencyKey: $collect->idempotencyKey.':collect',
                    ));

                    if ($payment->isRefused()) {
                        throw new UnitStayRefused(UnitStayResult::refused((string) $payment->refusal));
                    }
                }

                if ($refundAmount !== null && BigDecimal::of($refundAmount)->isPositive()) {
                    $this->processRefunds($actor, $locked, $refundAmount, $idempotencyKey ?? (string) Str::uuid());
                }

                $result = ($this->checkOutUnit)($actor, $locked);

                if ($result->isRefused()) {
                    throw new UnitStayRefused($result);
                }

                return $result;
            });
        } catch (UnitStayRefused $refused) {
            return $refused->result;
        }
    }

    private function processRefunds(User $actor, ReservationUnit $unit, string $refundAmount, string $idempotencyKey): void
    {
        $folios = $this->checkOutSettlement->folios($unit);
        $left = BigDecimal::of($refundAmount);
        $pool = $this->refundPool->refundPool($folios);
        $refundable = $pool->reduce(
            fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($this->refundPool->refundable($payment)),
            BigDecimal::zero(),
        );
        $deposit = $pool->filter(static fn (Payment $payment): bool => $payment->purpose === PaymentPurpose::SecurityDeposit)
            ->reduce(
                fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($this->refundPool->refundable($payment)),
                BigDecimal::zero(),
            );
        $balance = $this->checkOutSettlement->balance($folios);
        $credit = $balance->isNegative() ? $balance->negated() : BigDecimal::zero();
        $limit = $credit->isGreaterThan($deposit) ? $credit : $deposit;

        if ($left->isGreaterThan($limit) || $left->isGreaterThan($refundable)) {
            throw new UnitStayRefused(UnitStayResult::refused('refund_exceeds_payment'));
        }

        foreach ($pool as $payment) {
            if ($left->isZero()) {
                break;
            }

            $avail = $this->refundPool->refundable($payment);
            $part = $left->isLessThan($avail) ? $left : $avail;
            $result = ($this->refundHeldPayment)($actor, $payment, (string) $part->toScale(2), null, $idempotencyKey.':'.$payment->id);

            if ($result->isRefused()) {
                throw new UnitStayRefused(UnitStayResult::refused((string) $result->refusal));
            }

            $left = $left->minus($part);
        }
    }

    private function postDamage(User $actor, ReservationUnit $unit, CheckOutDamageData $damage, string $idempotencyKey): ?string
    {
        $item = $this->damageChargeItem->for($unit->property);

        if ($item === null) {
            return UnitStayResult::REFUSAL_DAMAGE_NOT_ALLOWED;
        }

        $result = ($this->postCharge)($actor, $unit, new NewChargeData(
            chargeItemId: $item->id,
            transactionCodeId: null,
            description: $damage->note === null ? null : $item->name.' · '.$damage->note,
            quantity: 1,
            unitAmount: $damage->amount,
            idempotencyKey: $idempotencyKey.':damage',
            ownFolio: true,
        ));

        return $result->refusal === PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED
            ? UnitStayResult::REFUSAL_DAMAGE_PRICE_FIXED
            : $result->refusal;
    }
}
