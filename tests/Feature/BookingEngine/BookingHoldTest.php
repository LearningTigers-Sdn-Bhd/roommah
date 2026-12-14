<?php

declare(strict_types=1);

use App\Actions\BookingEngine\ExpireBookingHolds;
use App\Actions\BookingEngine\PurgeBookingHoldGuestDetails;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use App\Events\Availability\InventoryChanged;
use App\Models\BookingEngine\BookingHold;
use App\Models\BookingEngine\BookingReturnAddress;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\Payment;
use App\Notifications\BookingEngine\LateOnlinePaymentRefundedNotification;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BookingEngine\BookingFixture;

test('an open hold consumes inventory until the exact expiry, even with cleanup delayed', function (): void {
    $setup = BookingFixture::make(rooms: 1);
    $arrival = CarbonImmutable::parse(BookingFixture::ARRIVAL);
    $departure = CarbonImmutable::parse(BookingFixture::DEPARTURE);
    $availability = app(AvailabilityService::class);
    $observed = [];
    Event::listen(InventoryChanged::class, function (InventoryChanged $event) use (&$observed): void {
        $observed[] = [$event->firstNight, $event->lastNight, DB::transactionLevel()];
    });
    $outerLevel = DB::transactionLevel();

    paymentPlaceHold($setup)[0]->assertCreated();
    expect($availability->availableForStay($setup['roomType'], $arrival, $departure))->toBe(0);
    $this->travel(20)->minutes();
    expect($availability->availableForStay($setup['roomType'], $arrival, $departure))->toBe(1)
        ->and(BookingHold::query()->sole()->status)->toBe(BookingHoldStatus::Held);

    expect(app(ExpireBookingHolds::class)())->toBe(1)
        ->and(app(ExpireBookingHolds::class)())->toBe(0)
        ->and($observed)->toBe(array_fill(0, 2, [BookingFixture::ARRIVAL, '2026-11-11', $outerLevel + 1]));
});

test('expired guest data is encrypted and purged without removing the hold', function (): void {
    $setup = BookingFixture::make();
    paymentPlaceHold($setup)[0]->assertCreated();
    $hold = BookingHold::query()->sole();
    expect($hold->getRawOriginal('guest_email'))->not->toBe('aisyah@example.com');
    $this->travel(20)->minutes();
    app(ExpireBookingHolds::class)();
    $this->travel(30)->days();

    expect(app(PurgeBookingHoldGuestDetails::class)())->toBe(1)
        ->and(app(PurgeBookingHoldGuestDetails::class)())->toBe(0)
        ->and($hold->refresh()->guest_email)->toBeNull()
        ->and($hold->status)->toBe(BookingHoldStatus::Expired);
});

test('the browser return only reports verification, regardless of webhook order', function (bool $webhookFirst): void {
    Notification::fake();
    $setup = BookingFixture::make(rooms: 1);
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->assertOk()->json('order_id');
    $url = "/webhooks/curlec/return/{$token}";
    $query = http_build_query(['razorpay_order_id' => $orderId, 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'signature']);
    $payload = paidOrderPayload($orderId);

    $setup['gateway']->acceptBrowserSignature = false;
    expect($this->get($url.'?'.$query)->assertStatus(303)->headers->get('Location'))->toContain('payment=failed');
    expect($this->get($url.'?razorpay_order_id[]=invalid')->assertStatus(303)->headers->get('Location'))->toContain('payment=failed');
    $setup['gateway']->acceptBrowserSignature = true;

    if ($webhookFirst) {
        paymentWebhook(PaymentMode::Test, 'order.paid', $payload)->assertOk();
    }

    expect($this->get($url.'?'.$query)->assertStatus(303)->headers->get('Location'))->toContain('payment=confirming');
    expect(Payment::query()->count())->toBe((int) $webhookFirst);
    paymentWebhook(PaymentMode::Test, 'order.paid', $payload)->assertOk();

    expect($setup['property']->reservations()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and(BookingHold::query()->sole()->status)->toBe(BookingHoldStatus::Confirmed);
})->with([false, true]);

test('InventoryChanged is dispatched inside a transaction for creation, release, confirmation and cancellation', function (): void {
    Notification::fake();
    $setup = BookingFixture::make(rooms: 2);
    $observed = [];
    Event::listen(InventoryChanged::class, function (InventoryChanged $event) use (&$observed): void {
        $observed[] = [$event->propertyId, $event->roomTypeId, $event->firstNight, $event->lastNight, DB::transactionLevel()];
    });
    $outerLevel = DB::transactionLevel();
    $headers = ['Authorization' => 'Bearer '.$setup['token'], 'X-Guest-IP' => '203.0.113.41'];

    $hold1 = $this->postJson(
        "/api/booking/v1/properties/{$setup['property']->code}/holds",
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        [...$headers, 'Idempotency-Key' => 'inv-create-1'],
    )->assertCreated()->json('token');

    $this->deleteJson("/api/booking/v1/holds/{$hold1}", [], $headers)->assertOk();

    $hold2 = (string) $this->postJson(
        "/api/booking/v1/properties/{$setup['property']->code}/holds",
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        [...$headers, 'Idempotency-Key' => 'inv-create-2'],
    )->assertCreated()->json('token');

    $orderId = (string) $this->postJson(
        "/api/booking/v1/holds/{$hold2}/payment",
        [],
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'inv-pay-2'],
    )->assertOk()->json('order_id');

    [$raw, $webhookHeaders] = BookingFixture::webhook(PaymentMode::Test, 'order.paid', [
        'payload' => [
            'order' => ['entity' => ['id' => $orderId]],
            'payment' => ['entity' => ['id' => 'pay_inv', 'order_id' => $orderId, 'amount' => 40000, 'currency' => 'MYR', 'status' => 'captured', 'captured' => true]],
        ],
    ], 'evt_inv_paid');
    $this->call('POST', '/webhooks/curlec/test', [], [], [], $webhookHeaders, $raw)->assertOk();

    $policy = RoomRevenuePolicy::query()->where('property_id', $setup['property']->id)
        ->where('code', SystemTransactionCode::CancellationRevenue->value)->firstOrFail();
    $policy->steps()->update(['percent' => '0.00']);

    $this->postJson(
        "/api/booking/v1/bookings/{$hold2}/cancellation",
        ['expected_refund' => '400.00'],
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'inv-cancel-2'],
    )->assertOk();

    // 4 transitions (create #1, release #1, create #2, confirm #2, cancel #2 = 5 events).
    expect($observed)->toBe(array_fill(0, 5, [
        $setup['property']->id,
        $setup['roomType']->id,
        BookingFixture::ARRIVAL,
        '2026-11-11',
        $outerLevel + 1,
    ]));
});

test('api-only browser return redirects to an approved return_url regardless of webhook order', function (bool $webhookFirst): void {
    Notification::fake();
    $setup = BookingFixture::make(rooms: 1, mode: 'api-only');
    BookingReturnAddress::factory()->for($setup['property'])->create(['url' => 'https://book.example.com/done?lang=en']);

    $holdToken = (string) $this->postJson(
        "/api/booking/v1/properties/{$setup['property']->code}/holds",
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'api-ret-hold'],
    )->assertCreated()->json('token');

    // Unapproved return address is refused.
    $this->postJson(
        "/api/booking/v1/holds/{$holdToken}/payment",
        ['return_url' => 'https://evil.example.com/phish'],
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'api-ret-bad'],
    )->assertUnprocessable();

    $orderId = (string) $this->postJson(
        "/api/booking/v1/holds/{$holdToken}/payment",
        ['return_url' => 'https://book.example.com/done?lang=en'],
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'api-ret-pay'],
    )->assertOk()->json('order_id');

    [$raw, $webhookHeaders] = BookingFixture::webhook(PaymentMode::Test, 'order.paid', [
        'payload' => [
            'order' => ['entity' => ['id' => $orderId]],
            'payment' => ['entity' => ['id' => 'pay_api_ret', 'order_id' => $orderId, 'amount' => 40000, 'currency' => 'MYR', 'status' => 'captured', 'captured' => true]],
        ],
    ], 'evt_api_ret');

    if ($webhookFirst) {
        $this->call('POST', '/webhooks/curlec/test', [], [], [], $webhookHeaders, $raw)->assertOk();
    }

    $query = http_build_query(['razorpay_order_id' => $orderId, 'razorpay_payment_id' => 'pay_api_ret', 'razorpay_signature' => 'sig']);
    $location = $this->get("/webhooks/curlec/return/{$holdToken}?{$query}")->assertStatus(303)->headers->get('Location');
    expect($location)->toBe('https://book.example.com/done?lang=en&'.http_build_query(['hold' => $holdToken, 'payment' => 'confirming']));

    $this->call('POST', '/webhooks/curlec/test', [], [], [], $webhookHeaders, $raw)->assertOk();
    expect($setup['property']->reservations()->count())->toBe(1);
})->with([false, true]);

test('a late payment confirms when the room is free and refunds when taken', function (bool $roomTaken): void {
    Notification::fake();
    $setup = BookingFixture::make(rooms: 1);
    $headers = ['Authorization' => 'Bearer '.$setup['token'], 'X-Guest-IP' => '203.0.113.42'];

    $lateHoldToken = (string) $this->postJson(
        "/api/booking/v1/properties/{$setup['property']->code}/holds",
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        [...$headers, 'Idempotency-Key' => 'late-hold'],
    )->assertCreated()->json('token');

    $orderId = (string) $this->postJson(
        "/api/booking/v1/holds/{$lateHoldToken}/payment",
        [],
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'late-pay'],
    )->assertOk()->json('order_id');

    $this->travel(20)->minutes();
    expect(app(ExpireBookingHolds::class)())->toBe(1);

    if ($roomTaken) {
        $otherHoldToken = (string) $this->postJson(
            "/api/booking/v1/properties/{$setup['property']->code}/holds",
            BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
            [...$headers, 'Idempotency-Key' => 'winner-hold'],
        )->assertCreated()->json('token');

        $winnerOrderId = (string) $this->postJson(
            "/api/booking/v1/holds/{$otherHoldToken}/payment",
            [],
            ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'winner-pay'],
        )->assertOk()->json('order_id');

        [$winRaw, $winHeaders] = BookingFixture::webhook(PaymentMode::Test, 'order.paid', [
            'payload' => [
                'order' => ['entity' => ['id' => $winnerOrderId]],
                'payment' => ['entity' => ['id' => 'pay_win', 'order_id' => $winnerOrderId, 'amount' => 40000, 'currency' => 'MYR', 'status' => 'captured', 'captured' => true]],
            ],
        ], 'evt_winner');
        $this->call('POST', '/webhooks/curlec/test', [], [], [], $winHeaders, $winRaw)->assertOk();
    }

    [$lateRaw, $lateHeaders] = BookingFixture::webhook(PaymentMode::Test, 'order.paid', [
        'payload' => [
            'order' => ['entity' => ['id' => $orderId]],
            'payment' => ['entity' => ['id' => 'pay_late', 'order_id' => $orderId, 'amount' => 40000, 'currency' => 'MYR', 'status' => 'captured', 'captured' => true]],
        ],
    ], 'evt_late');
    $this->call('POST', '/webhooks/curlec/test', [], [], [], $lateHeaders, $lateRaw)->assertOk();

    if ($roomTaken) {
        expect($setup['property']->reservations()->count())->toBe(1)
            ->and(BookingHold::query()->where('token', $lateHoldToken)->sole()->status)->toBe(BookingHoldStatus::Expired)
            ->and(GatewayPayment::query()->where('order_id', $orderId)->sole()->status)->toBe(GatewayPaymentStatus::Paid)
            ->and(GatewayRefund::query()->sole()->status)->toBe(GatewayRefundStatus::Pending)
            ->and($setup['gateway']->refunds)->toHaveCount(1);
        Notification::assertSentOnDemand(LateOnlinePaymentRefundedNotification::class);
    } else {
        expect($setup['property']->reservations()->count())->toBe(1)
            ->and(BookingHold::query()->where('token', $lateHoldToken)->sole()->status)->toBe(BookingHoldStatus::Confirmed)
            ->and(GatewayRefund::query()->count())->toBe(0);
    }
})->with([false, true]);

test('hold checkout validates phone, nationality, lists and ID bounds and stores E.164 phone numbers', function (): void {
    $setup = BookingFixture::make();
    $url = "/api/booking/v1/properties/{$setup['property']->code}/holds";
    $headers = ['Authorization' => 'Bearer '.$setup['token'], 'X-Guest-IP' => '203.0.113.43'];
    $base = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);

    // Malformed IDs, invalid nationality, invalid phone, and non-list child_ages all answer 422 cleanly (never 500).
    foreach ([
        [...$base, 'guest' => [...$base['guest'], 'nationality' => 'XX']],
        [...$base, 'guest' => [...$base['guest'], 'phone' => 'not-a-phone']],
        [...$base, 'lines' => [[...$base['lines'][0], 'room_type_id' => '99999999999999999999']]],
        [...$base, 'lines' => [[...$base['lines'][0], 'rate_plan_id' => '1e99999999']]],
        [...$base, 'lines' => [[...$base['lines'][0], 'child_ages' => ['1' => 5]]]],
    ] as $index => $badPayload) {
        $this->postJson($url, $badPayload, [...$headers, 'Idempotency-Key' => 'bad-'.$index])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_fields');
    }

    $localPhone = $base;
    $localPhone['guest']['phone'] = '0123456789';
    $token = (string) $this->postJson($url, $localPhone, [...$headers, 'Idempotency-Key' => 'good-e164'])
        ->assertCreated()->json('token');

    expect(BookingHold::query()->where('token', $token)->sole()->guest_phone)->toBe('+60123456789');
});
