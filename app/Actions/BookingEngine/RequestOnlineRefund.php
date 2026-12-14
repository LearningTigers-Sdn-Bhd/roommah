<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Actions\Payments\PaymentResult;
use App\Data\BookingEngine\OnlineRefundResult;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentStatus;
use App\Jobs\BookingEngine\SendOnlineRefundJob;
use App\Models\Folio\Folio;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\Payment;
use App\Models\Platform\Activity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Save a Pending refund of one Curlec payment and send it to Curlec after commit. Nothing posts on the folio until the
 * webhook confirms. The parts name each `payments` row and its share, and one refund for a group costs one Curlec fee.
 * A late payment whose rooms are taken has no parts. The Curlec payment and the folios are locked first, so two requests
 * never exceed a payment. A null actor is an automatic refund. A repeat of `$idempotencyKey` returns the first refund.
 */
final class RequestOnlineRefund
{
    /**
     * @param  list<array{payment: Payment, amount: string}>  $parts
     */
    public function __invoke(?User $actor, GatewayPayment $gatewayPayment, array $parts, string $amount, string $idempotencyKey, ?string $reason = null): OnlineRefundResult
    {
        if (preg_match('/^\d+(\.\d{1,2})?$/', $amount) !== 1 || BigDecimal::of($amount)->isLessThanOrEqualTo(0)) {
            return OnlineRefundResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        return DB::transaction(function () use ($actor, $gatewayPayment, $parts, $amount, $idempotencyKey, $reason): OnlineRefundResult {
            $locked = GatewayPayment::query()->where('property_id', $gatewayPayment->property_id)->lockForUpdate()->findOrFail($gatewayPayment->id);
            $existing = GatewayRefund::query()
                ->where('property_id', $locked->property_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing->gateway_payment_id === $locked->id && BigDecimal::of($existing->amount)->isEqualTo($amount)
                    ? OnlineRefundResult::replayed($existing)
                    : OnlineRefundResult::refused(PaymentResult::REFUSAL_NOT_REFUNDABLE);
            }

            if ($locked->status !== GatewayPaymentStatus::Paid || $locked->gateway_payment_id === null) {
                return OnlineRefundResult::refused(PaymentResult::REFUSAL_NOT_REFUNDABLE);
            }

            $sum = array_reduce($parts, static fn (BigDecimal $total, array $part): BigDecimal => $total->plus($part['amount']), BigDecimal::zero());

            if ($parts !== [] && ! $sum->isEqualTo($amount)) {
                throw new InvalidArgumentException('The parts of an online refund must add up to its amount.');
            }

            $taken = GatewayRefund::query()
                ->where('gateway_payment_id', $locked->id)
                ->whereIn('status', [GatewayRefundStatus::Pending->value, GatewayRefundStatus::Processed->value])
                ->sum('amount');

            if (BigDecimal::of($amount)->isGreaterThan(BigDecimal::of($locked->amount)->minus((string) ($taken ?: '0')))) {
                return OnlineRefundResult::refused(PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT);
            }

            $refusal = $this->refusalForParts($locked, $parts);

            if ($refusal !== null) {
                return OnlineRefundResult::refused($refusal);
            }

            $refund = GatewayRefund::query()->create([
                'property_id' => $locked->property_id,
                'gateway_payment_id' => $locked->id,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'status' => GatewayRefundStatus::Pending,
                'reason' => $reason,
                'requested_by' => $actor?->id,
            ]);

            foreach ($parts as $part) {
                $refund->parts()->create(['payment_id' => $part['payment']->id, 'amount' => $part['amount']]);
            }

            activity()
                ->causedBy($actor)
                ->event('payment.online_refund_requested')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'gateway_refund_id' => $refund->id,
                    'amount' => $refund->amount,
                    'reason' => $reason,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Online refund requested');

            SendOnlineRefundJob::dispatch($refund->id)->afterCommit();

            return OnlineRefundResult::requested($refund);
        });
    }

    /**
     * @param  list<array{payment: Payment, amount: string}>  $parts
     */
    private function refusalForParts(GatewayPayment $gatewayPayment, array $parts): ?string
    {
        if ($parts === []) {
            return null;
        }

        $folioIds = array_map(static fn (array $part): int => $part['payment']->folio_id, $parts);
        $folios = Folio::query()->where('property_id', $gatewayPayment->property_id)->whereIn('id', $folioIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $seen = [];

        foreach ($parts as $part) {
            $payment = $part['payment'];
            $payment->loadMissing('paymentMethod');

            if (isset($seen[$payment->id]) || BigDecimal::of($part['amount'])->isLessThanOrEqualTo(0)
                || $payment->property_id !== $gatewayPayment->property_id || $payment->reference !== $gatewayPayment->gateway_payment_id
                || $payment->refund_of_id !== null
                || $payment->status !== PaymentStatus::Completed
                || $payment->paymentMethod->type !== PaymentMethodType::Online) {
                return PaymentResult::REFUSAL_NOT_REFUNDABLE;
            }
            $seen[$payment->id] = true;

            if ($folios->get($payment->folio_id)?->status !== FolioStatus::Open) {
                return PaymentResult::REFUSAL_FOLIO_NOT_OPEN;
            }

            $left = BigDecimal::of((string) $payment->amount)->minus((string) ($payment->refunds()->sum('amount') ?: '0'));

            if ($left->isLessThan($part['amount'])) {
                return PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT;
            }
        }

        return null;
    }
}
