<?php

declare(strict_types=1);

namespace App\Integrations\Curlec;

use App\Enums\Payments\PaymentMode;

/**
 * The one contract that talks to Curlec, which documents the Razorpay API. Each call names the payment mode, which picks
 * the live or the test keys. A test key never falls back to the live one, so a Test site cannot take real money.
 */
interface CurlecGateway
{
    public function keyId(PaymentMode $mode): string;

    public function account(): string;

    public function isConfigured(PaymentMode $mode): bool;

    /**
     * Create an order and return its ID. `$amountInSubunits` is the smallest currency unit, such as sen.
     *
     * @throws CurlecRequestFailed
     */
    public function createOrder(PaymentMode $mode, int $amountInSubunits, string $currency, string $receipt, string $holdToken): string;

    /**
     * Ask Curlec to refund part or all of a payment, and return the refund's ID. `$receipt` is Curlec's idempotency key, so
     * a repeat returns null: the first request reached Curlec, and the webhook will report it.
     *
     * @throws CurlecRequestFailed Worth asking again.
     * @throws CurlecRefundRefused Asking again will not help.
     */
    public function refund(PaymentMode $mode, string $paymentId, int $amountInSubunits, string $receipt, int $refundId): ?string;

    /**
     * Whether the signature the guest's browser brought back was made by Curlec for this order and payment.
     */
    public function verifySignature(PaymentMode $mode, string $orderId, string $paymentId, string $signature): bool;

    /** @return array<string, mixed>|null */
    public function capturedForOrder(PaymentMode $mode, string $orderId): ?array;

    /** @return array<string, mixed>|null */
    public function capturedPayment(PaymentMode $mode, string $paymentId): ?array;

    /**
     * Whether a webhook's signature matches its raw body.
     */
    public function verifyWebhook(PaymentMode $mode, string $rawBody, string $signature): bool;
}
