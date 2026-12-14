<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Actions\BookingEngine\ProcessCurlecEvent;
use App\Actions\BookingEngine\SaveGatewayEvent;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Exceptions\ActionRefused;
use App\Integrations\Curlec\CurlecGateway;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Jobs\BookingEngine\ProcessCurlecEventJob;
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

        return $this->post($order, $paymentId, $entity);
    }

    public function recover(GatewayPayment $order): void
    {
        $entity = $this->gateway->capturedForOrder($order->mode, $order->order_id);
        if ($entity === null) {
            return;
        }

        $id = $entity['id'] ?? null;
        if (! is_string($id) || ($entity['order_id'] ?? null) !== $order->order_id || ! $this->post($order, $id, $entity)) {
            throw ActionRefused::because(__('A previous payment needs review. Ask the front desk for help.'), 'payment_pending', 409);
        }
    }

    /** @param array<string, mixed> $entity */
    private function post(GatewayPayment $order, string $paymentId, array $entity): bool
    {
        $payload = ['payload' => ['payment' => ['entity' => $entity]]];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $event = ($this->save)($order->mode, 'browser:'.hash('sha256', $raw), 'payment.captured', $payload, $raw);

        if (! ($this->process)($event)) {
            ProcessCurlecEventJob::dispatch($event->id);

            return false;
        }

        return $order->refresh()->status === GatewayPaymentStatus::Paid && $order->gateway_payment_id === $paymentId;
    }
}
