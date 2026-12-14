<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Actions\Payments\AlertOnlinePaymentProblem;
use App\Actions\Payments\AlertOnlineRefundProblem;
use App\Actions\Payments\RecordCapturedStayOrder;
use App\Actions\Payments\RequestOnlineRefund;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Models\Payments\GatewayEvent;
use App\Models\Payments\GatewayPayment;
use App\Notifications\BookingEngine\LateOnlinePaymentRefundedNotification;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Act on one saved Curlec event. An order we did not create is kept as unmatched and finance is alerted, because money
 * moved. An event for a payment of the other mode is ignored. Returns false when the booking or a refund's folio line
 * could not be made: the event stays unprocessed for the queue to retry, and finance is alerted on the first attempt
 * only. See SEC-07.
 */
final class ProcessCurlecEvent
{
    public function __construct(
        private MarkBookingHoldPaid $markBookingHoldPaid,
        private ConfirmBookingHold $confirmBookingHold,
        private AlertOnlinePaymentProblem $alert,
        private AlertOnlineRefundProblem $alertRefund,
        private RequestOnlineRefund $requestOnlineRefund,
        private ProcessCurlecRefundEvent $refundEvents,
        private RecordCapturedStayOrder $stayPayment,
    ) {}

    public function __invoke(GatewayEvent $event, bool $isFirstAttempt = true): bool
    {
        if ($event->processed_at !== null) {
            return true;
        }

        $isDone = match ($event->event_type) {
            'order.paid', 'payment.captured' => $this->orderPaid($event, $isFirstAttempt),
            'payment.failed' => $this->paymentFailed($event),
            'refund.processed' => ($this->refundEvents)->processed($event, $isFirstAttempt),
            'refund.failed' => ($this->refundEvents)->failed($event),
            default => true,
        };

        if ($isDone) {
            $event->update(['processed_at' => now()]);
        }

        return $isDone;
    }

    private function orderPaid(GatewayEvent $event, bool $isFirstAttempt): bool
    {
        $orderId = $event->event_type === 'order.paid' ? data_get($event->payload, 'payload.order.entity.id')
            : data_get($event->payload, 'payload.payment.entity.order_id');
        $payment = $this->payment($event, $orderId);

        if ($payment === null) {
            if (is_string($orderId) && $orderId !== '') {
                $this->recordUnmatched($event, $orderId);
            }

            return true;
        }

        if ($event->event_type === 'payment.captured' && $payment->reservation_unit_id === null) {
            return true;
        }

        if (! $this->matchesPaidAmount($event, $payment)) {
            if ($isFirstAttempt) {
                ($this->alert)($payment, __('Payment details did not match order :order. Nothing was posted; check the Curlec dashboard.', ['order' => $payment->order_id]));
            }

            return true;
        }

        if (! $this->record($payment, GatewayPaymentStatus::Paid, $event)) {
            ($this->alert)($payment, __('Two payment IDs were reported for order :order. Check the Curlec dashboard.', ['order' => $payment->order_id]));

            return true;
        }
        if ($payment->reservation_unit_id !== null) {
            $reason = ($this->stayPayment)($payment->refresh());
            if ($reason !== null && $isFirstAttempt) {
                ($this->alert)($payment, __('A captured stay payment could not be posted (:code). Review the stay folio.', ['code' => $reason]));
            }

            return $reason === null;
        }

        $hold = $payment->hold()->where('property_id', $payment->property_id)->firstOrFail();

        if (! ($this->markBookingHoldPaid)($hold)) {
            $this->refundLatePayment($payment->refresh());

            return true;
        }

        $result = ($this->confirmBookingHold)($hold, $payment->refresh());

        if ($result->reservation !== null) {
            return true;
        }

        if ($isFirstAttempt) {
            ($this->alert)($payment, __('The guest paid and the booking was refused (:code). It will be tried again.', ['code' => (string) $result->refusal]));
        }

        return false;
    }

    /**
     * A paid order we did not create is kept with its payload, so finance can match it by hand. Alerting twice for the
     * same event would only add noise.
     */
    private function recordUnmatched(GatewayEvent $event, string $orderId): void
    {
        if (GatewayEvent::query()->whereKey($event->id)->whereNull('unmatched_at')->update(['unmatched_at' => now()]) === 0) {
            return;
        }

        $amount = data_get($event->payload, 'payload.payment.entity.amount');
        $currency = data_get($event->payload, 'payload.payment.entity.currency');

        ($this->alert)->unmatched(
            $event,
            $orderId,
            is_int($amount) ? (string) BigDecimal::ofUnscaledValue($amount, 2) : '?',
            is_string($currency) ? $currency : '?',
        );
    }

    /**
     * The event's payment must be in the same mode, for our order, and for the exact amount and currency of the property.
     */
    private function matchesPaidAmount(GatewayEvent $event, GatewayPayment $payment): bool
    {
        $property = $payment->property()->first();

        if ($property === null) {
            return false;
        }

        $currency = $payment->stay_currency ?? $property->settings()->value('currency');
        $payloadCurrency = data_get($event->payload, 'payload.payment.entity.currency');
        $payloadAmount = data_get($event->payload, 'payload.payment.entity.amount');
        $paymentId = data_get($event->payload, 'payload.payment.entity.id');

        if (! is_string($currency) || ! is_string($payloadCurrency) || ! is_int($payloadAmount)
            || ! is_string($paymentId) || $paymentId === '' || strlen($paymentId) > 255
            || data_get($event->payload, 'payload.payment.entity.order_id') !== $payment->order_id
            || data_get($event->payload, 'payload.payment.entity.captured') !== true
            || data_get($event->payload, 'payload.payment.entity.status') !== 'captured') {
            return false;
        }

        if (mb_strtoupper($payloadCurrency) !== mb_strtoupper($currency)) {
            return false;
        }

        return $payloadAmount === Money::of($payment->amount, $currency)->getMinorAmount()->toInt();
    }

    /**
     * A failed attempt only changes the record. The guest can retry the same order until the hold expires.
     */
    private function paymentFailed(GatewayEvent $event): bool
    {
        $payment = $this->payment($event, data_get($event->payload, 'payload.payment.entity.order_id'));

        if ($payment !== null) {
            $this->record($payment, GatewayPaymentStatus::Failed, $event);
        }

        return true;
    }

    /**
     * The rooms of a late payment are taken: give all of it back, and tell the guest, staff and finance once.
     */
    private function refundLatePayment(GatewayPayment $payment): void
    {
        $result = ($this->requestOnlineRefund)(null, $payment, [], (string) $payment->amount, "late:{$payment->order_id}", __('Paid after the hold expired and the rooms are taken'));

        if ($result->isRefused()) {
            ($this->alert)($payment, __('The guest paid after the hold expired and the rooms are taken. No booking was made, and the refund was refused (:code). Refund the whole payment from the Curlec dashboard.', ['code' => (string) $result->refusal]));

            return;
        }

        if ($result->replayed || $result->refund === null) {
            return;
        }

        ($this->alertRefund)($result->refund, __('A guest paid :amount after the hold expired and the rooms are taken. No booking was made, and the whole payment is being refunded automatically.', ['amount' => $payment->amount]));

        $hold = $payment->hold;
        $property = $payment->property()->with('settings')->first();

        if ($property === null || ! filled($hold->guest_email)) {
            return;
        }

        Notification::route('mail', (string) $hold->guest_email)->notify(new LateOnlinePaymentRefundedNotification(
            guestName: (string) $hold->guest_name,
            propertyName: $property->name,
            amount: $property->settings->currency.' '.$payment->amount,
        ));
    }

    /**
     * The payment of an order, only when it was made in the event's mode. A test-signed event never touches a live order.
     */
    private function payment(GatewayEvent $event, mixed $orderId): ?GatewayPayment
    {
        return is_string($orderId)
            ? GatewayPayment::query()->where('order_id', $orderId)
                ->where('gateway_account', $event->gateway_account)->where('mode', $event->mode->value)->first()
            : null;
    }

    /**
     * Only a move the status allows is saved, so a late `payment.failed` cannot undo a Paid order.
     */
    private function record(GatewayPayment $payment, GatewayPaymentStatus $status, GatewayEvent $event): bool
    {
        return DB::transaction(function () use ($payment, $status, $event): bool {
            $locked = GatewayPayment::query()->where('property_id', $payment->property_id)->lockForUpdate()->findOrFail($payment->id);
            $entity = data_get($event->payload, 'payload.payment.entity');
            $paymentId = data_get($entity, 'id');

            if ($status === GatewayPaymentStatus::Paid && $locked->status === GatewayPaymentStatus::Paid) {
                return $locked->gateway_payment_id === $paymentId;
            }

            if ($locked->status->canTransitionTo($status)) {
                $locked->update([
                    'status' => $status,
                    'gateway_payment_id' => $status === GatewayPaymentStatus::Paid ? $paymentId : $locked->gateway_payment_id,
                    'gateway_payload' => is_array($entity) ? $entity : $locked->gateway_payload,
                ]);
            }

            return true;
        });
    }
}
