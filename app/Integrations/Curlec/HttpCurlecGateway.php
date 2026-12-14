<?php

declare(strict_types=1);

namespace App\Integrations\Curlec;

use App\Enums\Payments\PaymentMode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Curlec over HTTP. Order notes hold only the app name and the hold token, because guest identity data never goes to the
 * gateway. Every call has a timeout. With no secret set, every signature fails.
 */
final class HttpCurlecGateway implements CurlecGateway
{
    public function keyId(PaymentMode $mode): string
    {
        return $this->credential($mode, 'key_id');
    }

    public function account(): string
    {
        return (string) config('services.curlec.account', 'primary');
    }

    public function isConfigured(PaymentMode $mode): bool
    {
        return $this->credential($mode, 'key_id') !== '' && $this->credential($mode, 'key_secret') !== '';
    }

    public function createOrder(PaymentMode $mode, int $amountInSubunits, string $currency, string $receipt, string $holdToken): string
    {
        try {
            $response = $this->client($mode)
                ->post($this->url('/orders'), [
                    'amount' => $amountInSubunits,
                    'currency' => $currency,
                    'receipt' => $receipt,
                    'notes' => ['app' => 'roommah', 'hold' => $holdToken],
                ]);
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        $orderId = $response->json('id');

        if (! $response->successful() || ! is_string($orderId) || $orderId === '') {
            throw new CurlecRequestFailed('Curlec refused the order with status '.$response->status().'.');
        }

        return $orderId;
    }

    public function refund(PaymentMode $mode, string $paymentId, int $amountInSubunits, string $receipt, int $refundId): ?string
    {
        try {
            $response = $this->client($mode)
                ->post($this->url('/payments/'.rawurlencode($paymentId).'/refund'), [
                    'amount' => $amountInSubunits,
                    'receipt' => $receipt,
                    'notes' => ['app' => 'roommah', 'refund' => (string) $refundId],
                ]);
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        $curlecRefundId = $response->json('id');

        if ($response->successful() && is_string($curlecRefundId) && $curlecRefundId !== '') {
            return $curlecRefundId;
        }

        $description = (string) $response->json('error.description');

        if (Str::contains($description, 'duplicate', ignoreCase: true)) {
            return null;
        }

        if ($response->serverError()
            || in_array($response->status(), [401, 429], true)
            || Str::contains($description, ['balance', 'in progress', 'already running'], ignoreCase: true)) {
            throw new CurlecRequestFailed($description !== '' ? $description : 'Curlec answered the refund with status '.$response->status().'.');
        }

        throw new CurlecRefundRefused($description !== '' ? $description : 'Curlec refused the refund with status '.$response->status().'.');
    }

    public function verifySignature(PaymentMode $mode, string $orderId, string $paymentId, string $signature): bool
    {
        return $this->matches($orderId.'|'.$paymentId, $this->credential($mode, 'key_secret'), $signature);
    }

    public function capturedForOrder(PaymentMode $mode, string $orderId): ?array
    {
        try {
            $response = $this->client($mode)->withOptions(['allow_redirects' => false])
                ->get($this->url('/orders/'.rawurlencode($orderId).'/payments'));
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        $items = $response->json('items');
        if (! $response->successful() || ! is_array($items) || ! array_is_list($items)) {
            throw new CurlecRequestFailed('Curlec could not verify order payments.');
        }

        foreach ($items as $item) {
            if (! is_array($item) || ($item['order_id'] ?? null) !== $orderId || ! is_string($item['id'] ?? null)) {
                throw new CurlecRequestFailed('Unexpected Curlec order payment.');
            }
            if (($item['status'] ?? null) === 'captured' && ($item['captured'] ?? null) === true) {
                return $item;
            }
        }

        return null;
    }

    public function capturedPayment(PaymentMode $mode, string $paymentId): ?array
    {
        try {
            $response = $this->client($mode)->withOptions(['allow_redirects' => false])
                ->get($this->url('/payments/'.rawurlencode($paymentId)));
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        $entity = $response->json();
        if (! $response->successful() || ! is_array($entity)) {
            throw new CurlecRequestFailed('Curlec could not verify payment details.');
        }

        return ($entity['captured'] ?? null) === true && ($entity['status'] ?? null) === 'captured' ? $entity : null;
    }

    public function verifyWebhook(PaymentMode $mode, string $rawBody, string $signature): bool
    {
        return $this->matches($rawBody, $this->credential($mode, 'webhook_secret'), $signature);
    }

    private function client(PaymentMode $mode): PendingRequest
    {
        return Http::withBasicAuth($this->keyId($mode), $this->credential($mode, 'key_secret'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.curlec.base_url', 'https://api.razorpay.com/v1'), '/').$path;
    }

    /**
     * A live key from `services.curlec`, or a test key from `services.curlec.test`. A test key never falls back to the
     * live one.
     */
    private function credential(PaymentMode $mode, string $name): string
    {
        return (string) config($mode === PaymentMode::Test ? "services.curlec.test.{$name}" : "services.curlec.{$name}");
    }

    private function matches(string $message, string $secret, string $signature): bool
    {
        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $message, $secret), $signature);
    }
}
