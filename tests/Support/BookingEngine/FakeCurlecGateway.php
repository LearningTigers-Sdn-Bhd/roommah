<?php

declare(strict_types=1);

namespace Tests\Support\BookingEngine;

use App\Enums\Payments\PaymentMode;
use App\Integrations\Curlec\CurlecGateway;
use RuntimeException;

/**
 * A Curlec that answers without a network call, and records what it was asked. Test-only.
 */
final class FakeCurlecGateway implements CurlecGateway
{
    /** @var list<array{mode: string, amount: int, currency: string, receipt: string, hold: string}> */
    public array $orders = [];

    /** @var list<array{mode: string, payment_id: string, amount: int, receipt: string, refund: int}> */
    public array $refunds = [];

    public ?RuntimeException $orderFailure = null;

    public ?RuntimeException $refundFailure = null;

    public bool $acceptBrowserSignature = true;

    /** @var array<string, array<string, mixed>> */
    public array $captures = [];

    public function capturedForOrder(PaymentMode $mode, string $orderId): ?array
    {
        foreach ($this->captures as $key => $entity) {
            if (str_starts_with($key, $mode->value.':') && ($entity['order_id'] ?? null) === $orderId) {
                return $entity;
            }
        }

        return null;
    }

    public function capturedPayment(PaymentMode $mode, string $paymentId): ?array
    {
        return $this->captures[$mode->value.':'.$paymentId] ?? null;
    }

    public function keyId(PaymentMode $mode): string
    {
        return $mode === PaymentMode::Test ? 'rzp_test_key' : 'rzp_live_key';
    }

    public function account(): string
    {
        return 'primary';
    }

    public function isConfigured(PaymentMode $mode): bool
    {
        return true;
    }

    public function createOrder(PaymentMode $mode, int $amountInSubunits, string $currency, string $receipt, string $holdToken): string
    {
        if ($this->orderFailure !== null) {
            throw $this->orderFailure;
        }

        $this->orders[] = ['mode' => $mode->value, 'amount' => $amountInSubunits, 'currency' => $currency, 'receipt' => $receipt, 'hold' => $holdToken];

        return 'order_'.count($this->orders);
    }

    public function refund(PaymentMode $mode, string $paymentId, int $amountInSubunits, string $receipt, int $refundId): ?string
    {
        if ($this->refundFailure !== null) {
            throw $this->refundFailure;
        }

        $this->refunds[] = ['mode' => $mode->value, 'payment_id' => $paymentId, 'amount' => $amountInSubunits, 'receipt' => $receipt, 'refund' => $refundId];

        return 'rfnd_'.count($this->refunds);
    }

    public function verifySignature(PaymentMode $mode, string $orderId, string $paymentId, string $signature): bool
    {
        return $this->acceptBrowserSignature;
    }

    public function verifyWebhook(PaymentMode $mode, string $rawBody, string $signature): bool
    {
        $secret = (string) config($mode === PaymentMode::Test ? 'services.curlec.test.webhook_secret' : 'services.curlec.webhook_secret');

        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }
}
