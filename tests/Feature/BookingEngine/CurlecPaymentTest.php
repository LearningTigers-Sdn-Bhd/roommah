<?php

declare(strict_types=1);

use App\Actions\Payments\RequestOnlineRefund;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use App\Integrations\Curlec\CurlecRefundRefused;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Models\BookingEngine\BookingHold;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Payments\GatewayEvent;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\GatewayRefundPart;
use App\Models\Payments\Payment;
use App\Models\User;
use App\Notifications\BookingEngine\OnlineBookingReceivedNotification;
use App\Notifications\Payments\OnlinePaymentNeedsAttentionNotification;
use App\Notifications\Payments\OnlineRefundNeedsAttentionNotification;
use App\Notifications\Payments\UnmatchedGatewayPaymentNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\PropertyTestHelper;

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

test('starting a payment returns the checkout values and one order', function (): void {
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);

    paymentStart($setup, $token)->assertOk()->assertJsonPath('order_id', 'order_1')->assertJsonPath('amount', 40000)->assertJsonPath('test_mode', true);

    expect($setup['gateway']->orders)->toHaveCount(1)
        ->and(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Created);
});

test('a retry returns the same order', function (): void {
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);

    paymentStart($setup, $token, 'pay-a')->assertOk()->assertJsonPath('order_id', 'order_1');
    paymentStart($setup, $token, 'pay-b')->assertOk()->assertJsonPath('order_id', 'order_1');

    expect($setup['gateway']->orders)->toHaveCount(1);
});

test('five deliveries of one paid event make one booking and one payment', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    $staff = PropertyTestHelper::addStaff($setup['property']);
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');
    $payload = paidOrderPayload($orderId);

    for ($delivery = 0; $delivery < 5; $delivery++) {
        paymentWebhook(PaymentMode::Test, 'order.paid', $payload, 'evt_same')->assertOk()->assertJsonPath('ok', true);
    }

    expect(GatewayEvent::query()->count())->toBe(1)
        ->and(GatewayEvent::query()->sole()->processed_at)->not->toBeNull()
        ->and(Payment::query()->sole()->reference)->toBe('pay_1')
        ->and($setup['property']->reservations()->count())->toBe(1)
        ->and(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Paid);

    Notification::assertSentToTimes($staff, OnlineBookingReceivedNotification::class, 1);
});

test('a webhook with a bad signature answers 400 and saves nothing', function (): void {
    BookingFixture::make();

    $body = (string) json_encode(['event' => 'order.paid', 'payload' => []]);
    $this->call('POST', '/webhooks/curlec/test', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X-RAZORPAY-SIGNATURE' => 'wrong',
        'HTTP_X-RAZORPAY-EVENT-ID' => 'evt_bad',
    ], $body)->assertStatus(400);

    expect(GatewayEvent::query()->count())->toBe(0);
});

test('a paid payload mismatch posts nothing and alerts finance', function (array $mismatch): void {
    Notification::fake();
    $setup = BookingFixture::make();
    $staff = PropertyTestHelper::addStaff($setup['property']);
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');

    $payload = paidOrderPayload($orderId);
    $payload['payload']['payment']['entity'] = array_replace($payload['payload']['payment']['entity'], $mismatch);
    paymentWebhook(PaymentMode::Test, 'order.paid', $payload)->assertOk();

    expect(Payment::query()->count())->toBe(0)
        ->and($setup['property']->reservations()->count())->toBe(0)
        ->and(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Created);

    Notification::assertSentTo($staff, OnlinePaymentNeedsAttentionNotification::class);
})->with([
    'amount' => [['amount' => 100]],
    'fractional minor units' => [['amount' => 40000.5]],
    'currency' => [['currency' => 'USD']],
    'other order' => [['order_id' => 'order_other']],
    'uncaptured' => [['captured' => false, 'status' => 'authorized']],
]);

test('a paid order we did not create is kept as unmatched and admins are told', function (): void {
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    BookingFixture::make();

    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload('order_unknown'))->assertOk();

    $event = GatewayEvent::query()->sole();

    expect($event->unmatched_at)->not->toBeNull()
        ->and($event->processed_at)->not->toBeNull();

    Notification::assertSentTo($admin, UnmatchedGatewayPaymentNotification::class);
});

test('a test-signed event never confirms a live order', function (): void {
    $setup = BookingFixture::make();
    $setup['site']->update(['payment_mode' => PaymentMode::Live]);
    [, $token] = paymentPlaceHold($setup, 'hold-live');
    $orderId = (string) paymentStart($setup, $token, 'pay-live')->json('order_id');

    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();

    expect($setup['property']->reservations()->count())->toBe(0)
        ->and(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Created);
});

test('a failed attempt can still be paid on the same order', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');

    paymentWebhook(PaymentMode::Test, 'payment.failed', ['payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => $orderId]]]])->assertOk();
    expect(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Failed);

    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();
    paymentWebhook(PaymentMode::Test, 'payment.failed', ['payload' => ['payment' => ['entity' => ['id' => 'pay_stale', 'order_id' => $orderId]]]], 'evt_late_failure')->assertOk();
    expect(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Paid)
        ->and($setup['property']->reservations()->count())->toBe(1);
});

test('event IDs do not collide between test and live hooks', function (): void {
    BookingFixture::make();

    foreach (PaymentMode::cases() as $mode) {
        paymentWebhook($mode, 'payment.failed', [], 'evt_shared')->assertOk();
    }

    expect(GatewayEvent::query()->where('event_id', 'evt_shared')->count())->toBe(2);
});

test('a closed business date leaves the event unprocessed and posts nothing', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');

    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['status' => 'closed']);

    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();

    expect(Payment::query()->count())->toBe(0)
        ->and($setup['property']->reservations()->count())->toBe(0)
        ->and(GatewayEvent::query()->sole()->processed_at)->toBeNull();
});

test('a refund request with no Curlec id is sent once and posts on confirmation', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();
    $payment = GatewayPayment::query()->sole();

    $refund = app(RequestOnlineRefund::class)(
        null,
        $payment,
        [],
        '400.00',
        'test-refund',
    );

    expect($refund->refund)->not->toBeNull()
        ->and($setup['gateway']->refunds)->toHaveCount(1)
        ->and(GatewayRefund::query()->sole()->status)->toBe(GatewayRefundStatus::Pending);

    $refundRow = GatewayRefund::query()->sole();
    paymentWebhook(PaymentMode::Test, 'refund.processed', ['payload' => [
        'refund' => ['entity' => ['id' => 'rfnd_1', 'payment_id' => 'pay_1', 'amount' => 40000, 'currency' => 'MYR', 'notes' => ['app' => 'roommah', 'refund' => (string) $refundRow->id]]],
        'payment' => ['entity' => ['id' => 'pay_1', 'captured' => true]],
    ]])->assertOk();

    expect($refundRow->refresh()->status)->toBe(GatewayRefundStatus::Processed)
        ->and(Payment::query()->whereNotNull('refund_of_id')->count())->toBe(0);
});

test('a refund Curlec refuses for good becomes failed and alerts finance', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    $staff = PropertyTestHelper::addStaff($setup['property']);
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();

    $setup['gateway']->refundFailure = new CurlecRefundRefused('refund refused');
    app(RequestOnlineRefund::class)(null, GatewayPayment::query()->sole(), [], '400.00', 'refund-bad');

    $refund = GatewayRefund::query()->sole();
    expect($refund->status)->toBe(GatewayRefundStatus::Failed);

    Notification::assertSentTo($staff, OnlineRefundNeedsAttentionNotification::class);
});

test('a refund that cannot reach Curlec stays pending and alerts once', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();

    $setup['gateway']->refundFailure = new CurlecRequestFailed('balance too low');
    $request = app(RequestOnlineRefund::class);
    $request(null, GatewayPayment::query()->sole(), [], '100.00', 'refund-wait');
    $request(null, GatewayPayment::query()->sole(), [], '100.00', 'refund-wait-2');

    expect(GatewayRefund::query()->where('status', GatewayRefundStatus::Pending->value)->count())->toBe(2)
        ->and(GatewayRefund::query()->whereNotNull('failure_reason')->count())->toBe(2);
});

test('a refund larger than the payment is refused', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();

    $result = app(RequestOnlineRefund::class)(null, GatewayPayment::query()->sole(), [], '500.00', 'refund-too-big');

    expect($result->isRefused())->toBeTrue()
        ->and(GatewayRefund::query()->count())->toBe(0);
});

test('test and live gateway modes stay isolated and distinct events for one paid order create one booking', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->assertOk()->json('order_id');
    $payload = paidOrderPayload($orderId);

    // Live-signed webhook never confirms a Test order.
    paymentWebhook(PaymentMode::Live, 'order.paid', $payload, 'evt_wrong_mode')->assertOk();
    expect(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Created)
        ->and($setup['property']->reservations()->count())->toBe(0);

    // Two distinct event IDs for the same paid order produce one payment and one booking.
    paymentWebhook(PaymentMode::Test, 'order.paid', $payload, 'evt_order_a')->assertOk();
    paymentWebhook(PaymentMode::Test, 'order.paid', $payload, 'evt_order_b')->assertOk();

    expect($setup['property']->reservations()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and(BookingHold::query()->sole()->status)->toBe(BookingHoldStatus::Confirmed);

    // Switching the website to Live afterwards still refunds the historical Test payment with Test keys.
    $setup['site']->update(['payment_mode' => PaymentMode::Live]);
    app(RequestOnlineRefund::class)(null, GatewayPayment::query()->sole(), [], '100.00', 'mode-test-refund');
    expect($setup['gateway']->refunds[0]['mode'])->toBe(PaymentMode::Test->value);
});

test('cancelling a multi-unit booking creates one GatewayRefund with one part per unit and posts each unit refund on confirmation', function (): void {
    Notification::fake();
    $setup = BookingFixture::make(rooms: 2);
    $body = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);
    $body['lines'] = [$body['lines'][0], $body['lines'][0]];
    $body['total'] = '800.00';

    $token = (string) $this->postJson("/api/booking/v1/properties/{$setup['property']->code}/holds", $body, [
        'Authorization' => 'Bearer '.$setup['token'],
        'Idempotency-Key' => 'multi-hold',
        'X-Guest-IP' => '203.0.113.55',
    ])->assertCreated()->json('token');

    $orderId = (string) paymentStart($setup, $token, 'multi-pay')->assertOk()->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId, 'pay_multi', 80000))->assertOk();

    $policy = RoomRevenuePolicy::query()->where('property_id', $setup['property']->id)
        ->where('code', SystemTransactionCode::CancellationRevenue->value)->firstOrFail();
    $policy->steps()->update(['percent' => '0.00']);

    $this->postJson("/api/booking/v1/bookings/{$token}/cancellation", ['expected_refund' => '800.00'], [
        'Authorization' => 'Bearer '.$setup['token'],
        'Idempotency-Key' => 'multi-cancel',
    ])->assertOk()->assertJsonPath('refund', '800.00');

    $gatewayRefund = GatewayRefund::query()->sole();
    expect($gatewayRefund->amount)->toBe('800.00')
        ->and(GatewayRefundPart::query()->where('gateway_refund_id', $gatewayRefund->id)->count())->toBe(2);

    paymentWebhook(PaymentMode::Test, 'refund.processed', ['payload' => ['refund' => ['entity' => [
        'id' => (string) $gatewayRefund->gateway_refund_id,
        'payment_id' => 'pay_multi',
        'amount' => 80000,
        'currency' => 'MYR',
        'notes' => ['app' => 'roommah', 'refund' => (string) $gatewayRefund->id],
    ]]]], 'evt_multi_rfnd')->assertOk();

    expect(Payment::query()->whereNotNull('refund_of_id')->count())->toBe(2);
});
