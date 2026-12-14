<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

final class RecordBookingEngineMoney
{
    public function __construct(private PostCommissionEntry $post) {}

    public function __invoke(Reservation $reservation): void
    {
        DB::transaction(function () use ($reservation): void {
            $property = $reservation->property;
            if ($property->settings->currency !== 'MYR') {
                return;
            }

            $holds = BookingHold::query()->where('property_id', $property->id)->where('reservation_id', $reservation->id)->select('id');
            $payment = GatewayPayment::query()->where('property_id', $property->id)->whereIn('booking_hold_id', $holds)
                ->where('mode', PaymentMode::Live)->where('status', GatewayPaymentStatus::Paid)->first();
            if ($payment === null) {
                return;
            }

            ($this->post)($property, new CommissionEntryInputData(
                CommissionEntryType::Collected, Money::of($payment->amount, 'MYR'), reservationId: $reservation->id,
                gatewayPaymentId: $payment->id, idempotencyKey: 'collected:'.$payment->id,
            ));

            $this->recordRefunds($reservation, $payment);
        });
    }

    private function recordRefunds(Reservation $reservation, GatewayPayment $payment): void
    {
        $refunded = BigDecimal::zero();
        $refundFee = Money::of(config()->string('services.curlec.refund_fee'), 'MYR');
        $paymentFee = $payment->gateway_payload['fee'] ?? null;
        $refunds = GatewayRefund::query()->where('property_id', $reservation->property_id)->where('gateway_payment_id', $payment->id)
            ->where('status', GatewayRefundStatus::Processed)->orderBy('id')->get();

        foreach ($refunds as $refund) {
            $refunded = $refunded->plus($refund->amount);
            $cost = is_int($paymentFee) && $refunded->isGreaterThanOrEqualTo($payment->amount)
                ? $refundFee->plus(Money::ofMinor($paymentFee, 'MYR')) : $refundFee;

            ($this->post)($reservation->property, new CommissionEntryInputData(
                CommissionEntryType::Refunded, Money::of($refund->amount, 'MYR')->negated(), reservationId: $reservation->id,
                gatewayRefundId: $refund->id, idempotencyKey: 'refunded:'.$refund->id,
            ));

            if ($cost->isPositive()) {
                ($this->post)($reservation->property, new CommissionEntryInputData(
                    CommissionEntryType::RefundFee, $cost->negated(), reservationId: $reservation->id,
                    gatewayRefundId: $refund->id, idempotencyKey: 'refund-fee:'.$refund->id,
                ));
            }
        }
    }
}
