<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Actions\BookingEngine\ProcessCurlecEvent;
use App\Actions\BookingEngine\SaveGatewayEvent;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Exceptions\ActionRefused;
use App\Integrations\Curlec\CurlecGateway;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Models\Payments\GatewayPayment;
use App\Models\Reservations\ReservationUnit;
use SensitiveParameter;

final class ConfirmGuestStayPayment
{
    public function __construct(private CurlecGateway $gateway, private SaveGatewayEvent $save, private ProcessCurlecEvent $process) {}

    public function __invoke(ReservationUnit $stay, string $orderId, string $paymentId, #[SensitiveParameter] string $signature): bool
    {
        $order = GatewayPayment::query()->where('property_id', $stay->property_id)->where('reservation_unit_id', $stay->id)
            ->where('gateway_account', $this->gateway->account())->where('order_id', $orderId)->firstOrFail();
        if (! $this->gateway->verifySignature($order->mode, $orderId, $paymentId, $signature)) {
            throw ActionRefused::because(__('Payment confirmation could not be verified.'), 'invalid_payment_confirmation', 422);
        }

        try {
            $entity = $this->gateway->capturedPayment($order->mode, $paymentId);
        } catch (CurlecRequestFailed) {
            return false;
        }
        if ($entity === null || ($entity['id'] ?? null) !== $paymentId || ($entity['order_id'] ?? null) !== $orderId) {
            return false;
        }

        $payload = ['payload' => ['payment' => ['entity' => $entity]]];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $event = ($this->save)($order->mode, 'browser:'.hash('sha256', $raw), 'payment.captured', $payload, $raw);

        return ($this->process)($event) && $order->refresh()->status === GatewayPaymentStatus::Paid && $order->gateway_payment_id === $paymentId;
    }
}
