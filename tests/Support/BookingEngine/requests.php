<?php

declare(strict_types=1);

use App\Enums\Payments\PaymentMode;
use Illuminate\Testing\TestResponse;
use Tests\Support\BookingEngine\BookingFixture;

/**
 * @return array{0: TestResponse, 1: string}
 */
function paymentPlaceHold(array $setup, string $key = 'hold-1'): array
{
    $response = test()->postJson(
        "/api/booking/v1/properties/{$setup['property']->code}/holds",
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => $key, 'X-Guest-IP' => '203.0.113.30'],
    );

    return [$response, (string) $response->json('token')];
}

function paymentStart(array $setup, string $holdToken, string $key = 'pay-1', array $extra = []): TestResponse
{
    return test()->postJson(
        "/api/booking/v1/holds/{$holdToken}/payment",
        [],
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => $key, ...$extra],
    );
}

/**
 * @param  array<string, mixed>  $payload
 */
function paymentWebhook(PaymentMode $mode, string $eventType, array $payload, ?string $eventId = null): TestResponse
{
    [$body, $headers] = BookingFixture::webhook($mode, $eventType, $payload, $eventId);

    return test()->call('POST', $mode === PaymentMode::Test ? '/webhooks/curlec/test' : '/webhooks/curlec', [], [], [], $headers, $body);
}

/**
 * @return array<string, mixed>
 */
function paidOrderPayload(string $orderId, string $paymentId = 'pay_1', int $amount = 40000, string $currency = 'MYR'): array
{
    return ['payload' => [
        'order' => ['entity' => ['id' => $orderId]],
        'payment' => ['entity' => ['id' => $paymentId, 'order_id' => $orderId, 'amount' => $amount, 'currency' => $currency, 'status' => 'captured', 'captured' => true]],
    ]];
}
