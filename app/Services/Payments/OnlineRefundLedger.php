<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentStatus;
use App\Models\Folio\Folio;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\GatewayRefundPart;
use App\Models\Payments\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks online refunds waiting on Curlec. The folio ledger only posts when Curlec confirms, so a Pending refund counts
 * against the refundable balance and folio credit, while a Failed refund releases its reserved amount back.
 */
final class OnlineRefundLedger
{
    /** Eager-load the Pending sum as `pending_refunds_sum_amount`: `withSum([PENDING_SUM_RELATION => pendingParts(...)], 'amount')`. */
    public const string PENDING_SUM_RELATION = 'gatewayRefundParts as pending_refunds_sum_amount';

    /**
     * @param  Builder<GatewayRefundPart>  $query
     */
    public static function pendingParts(Builder $query): void
    {
        $query->whereHas('refund', static fn (Builder $refund) => $refund->where('status', GatewayRefundStatus::Pending->value));
    }

    /** @return Builder<GatewayRefund> */
    public function forFolio(Folio $folio): Builder
    {
        return GatewayRefund::query()
            ->where('property_id', $folio->property_id)
            ->whereHas('parts.payment', static fn ($query) => $query
                ->where('property_id', $folio->property_id)
                ->where('folio_id', $folio->id));
    }

    public function pendingOnPayment(Payment $payment): BigDecimal
    {
        $query = GatewayRefundPart::query()
            ->where('payment_id', $payment->id)
            ->whereHas('refund', static fn (Builder $refund) => $refund
                ->where('property_id', $payment->property_id)
                ->where('status', GatewayRefundStatus::Pending->value));

        return BigDecimal::of((string) ($query->sum('amount') ?: '0'));
    }

    public function pendingOnFolio(Folio $folio): BigDecimal
    {
        $query = GatewayRefundPart::query()
            ->whereHas('payment', static fn (Builder $payment) => $payment
                ->where('property_id', $folio->property_id)
                ->where('folio_id', $folio->id))
            ->whereHas('refund', static fn (Builder $refund) => $refund
                ->where('property_id', $folio->property_id)
                ->where('status', GatewayRefundStatus::Pending->value));

        return BigDecimal::of((string) ($query->sum('amount') ?: '0'));
    }

    /**
     * Remaining refundable amount on a payment after completed refunds and Pending online refunds.
     */
    public function leftOnPayment(Payment $payment): BigDecimal
    {
        $refunded = (string) (Payment::query()
            ->where('property_id', $payment->property_id)
            ->where('refund_of_id', $payment->id)
            ->sum('amount') ?: '0');

        return BigDecimal::of((string) $payment->amount)
            ->minus($refunded)
            ->minus($this->pendingOnPayment($payment));
    }

    /** @param BelongsTo<Payment, GatewayRefundPart> $payment */
    public static function withRefundSums(BelongsTo $payment): void
    {
        $payment->withSum('refunds', 'amount')
            ->withSum([self::PENDING_SUM_RELATION => self::pendingParts(...)], 'amount');
    }

    /**
     * Whether every part still holds enough unrefunded balance to retry this refund.
     */
    public function canStillRun(GatewayRefund $refund): bool
    {
        $refund->loadMissing(['parts.payment' => self::withRefundSums(...)]);
        foreach ($refund->parts as $part) {
            if ($part->payment->property_id !== $refund->property_id
                || $part->payment->status !== PaymentStatus::Completed
                || BigDecimal::of((string) $part->payment->amount)
                    ->minus((string) ($part->payment->getAttribute('refunds_sum_amount') ?? '0'))
                    ->minus((string) ($part->payment->getAttribute('pending_refunds_sum_amount') ?? '0'))
                    ->isLessThan((string) $part->amount)) {
                return false;
            }
        }

        return true;
    }
}
