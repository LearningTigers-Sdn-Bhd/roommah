<?php

declare(strict_types=1);

use App\Actions\Payments\RequestOnlineRefund;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use App\Models\Rates\Rate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BookingEngine\BookingFixture;

test('public offers quote the live price and report blocked occupancy', function (): void {
    $setup = BookingFixture::make();
    $url = "/api/booking/v1/properties/{$setup['property']->code}/offers";
    $headers = ['Authorization' => 'Bearer '.$setup['token']];
    $stay = ['arrival' => BookingFixture::ARRIVAL, 'departure' => BookingFixture::DEPARTURE, 'adults' => 2];

    $this->postJson($url, $stay, $headers)->assertOk()
        ->assertJsonPath('0.pay_online.total', '400.00')->assertJsonPath('0.rooms_left', 2);
    $this->postJson($url, [...$stay, 'adults' => 3], $headers)->assertOk()
        ->assertJsonPath('0.blocked.code', 'too_many_adults')->assertJsonPath('0.pay_online', null);
    $this->postJson($url, [...$stay, 'child_ages' => [4, 7]], $headers)->assertOk()
        ->assertJsonPath('0.blocked.code', 'too_many_children');
    $this->postJson($url, [...$stay, 'departure' => '2026-11-09'], $headers)->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_fields');
    $this->postJson($url, [...$stay, 'arrival' => '2027-04-15', 'departure' => '2027-04-16'], $headers)->assertUnprocessable()
        ->assertJsonPath('error.code', 'outside_window');
});

test('a hold refuses a stale quote and returns the current total', function (): void {
    $setup = BookingFixture::make();
    $payload = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);
    Rate::query()->where('property_id', $setup['property']->id)->where('date', BookingFixture::ARRIVAL)->update(['amount' => '250.00']);

    $this->postJson("/api/booking/v1/properties/{$setup['property']->code}/holds", $payload, [
        'Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'stale', 'X-Guest-IP' => '203.0.113.1',
    ])->assertUnprocessable()->assertJsonPath('error.code', 'price_changed')->assertJsonPath('error.current_total', '450.00');

    expect($setup['property']->reservations()->count())->toBe(0);
});

test('the calendar uses bounded queries across a long range', function (): void {
    $setup = BookingFixture::make();
    $path = "/api/booking/v1/properties/{$setup['property']->code}/calendar";
    DB::enableQueryLog();

    try {
        $this->getJson($path.'?from=2026-10-14&to=2026-12-13', ['Authorization' => 'Bearer '.$setup['token']])
            ->assertOk()->assertJsonCount(61);

        expect(count(DB::getQueryLog()))->toBeLessThan(50);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

test('public site, room-types and basket pricing endpoints return server figures and reject invalid input', function (): void {
    $setup = BookingFixture::make();
    $setup['property']->forceFill(['slug' => 'deluxe-resort'])->save();
    $headers = ['Authorization' => 'Bearer '.$setup['token']];

    $this->getJson('/api/booking/v1/sites/deluxe-resort', $headers)
        ->assertOk()
        ->assertJsonPath('property_code', $setup['property']->code);

    $this->getJson("/api/booking/v1/properties/{$setup['property']->code}/room-types", $headers)
        ->assertOk()
        ->assertJsonPath('0.id', $setup['roomType']->id);

    $pricingUrl = "/api/booking/v1/properties/{$setup['property']->code}/pricing";
    $this->postJson($pricingUrl, [
        'arrival' => BookingFixture::ARRIVAL,
        'departure' => BookingFixture::DEPARTURE,
        'nationality' => 'MY',
        'lines' => [[
            'room_type_id' => $setup['roomType']->id,
            'rate_plan_id' => $setup['plan']->id,
            'adults' => 2,
            'child_ages' => [],
        ]],
    ], $headers)->assertOk()->assertJsonPath('online_total', '400.00');

    // Malformed line IDs answer 422 invalid_fields instead of 500.
    $this->postJson($pricingUrl, [
        'arrival' => BookingFixture::ARRIVAL,
        'departure' => BookingFixture::DEPARTURE,
        'nationality' => 'MY',
        'lines' => [[
            'room_type_id' => '99999999999999999999',
            'rate_plan_id' => $setup['plan']->id,
            'adults' => 2,
        ]],
    ], $headers)->assertUnprocessable()->assertJsonPath('error.code', 'invalid_fields');
});

test('search requires the search ability and returns lowest prices only for bookable properties', function (): void {
    $first = BookingFixture::make(rooms: 1, rateCents: 20000);
    $second = BookingFixture::make(rooms: 1, rateCents: 15000);
    // Exhaust availability at the first property so it is excluded from search results.
    $this->postJson(
        "/api/booking/v1/properties/{$first['property']->code}/holds",
        BookingFixture::holdPayload($first['roomType'], $first['plan']),
        ['Authorization' => 'Bearer '.$first['token'], 'Idempotency-Key' => 'exhaust', 'X-Guest-IP' => '203.0.113.71'],
    )->assertCreated();

    $payload = ['arrival' => BookingFixture::ARRIVAL, 'departure' => BookingFixture::DEPARTURE, 'adults' => 2];

    // Standard microsite & api-only tokens do not have booking:search.
    $this->postJson('/api/booking/v1/search', $payload, ['Authorization' => 'Bearer '.$first['token']])->assertStatus(401);

    $searchToken = $first['client']->createToken('marketplace-search', [BookingClient::ABILITY_SEARCH])->plainTextToken;
    $this->postJson('/api/booking/v1/search', $payload, ['Authorization' => 'Bearer '.$searchToken])
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.code', $second['property']->code)
        ->assertJsonPath('0.lowest_price', '300.00');
});

test('booking-engine artisan commands maintain holds/refunds and create or rotate the microsite token', function (): void {
    Notification::fake();
    $origin = now();
    $setup = BookingFixture::make();

    $holdToken = (string) $this->postJson(
        "/api/booking/v1/properties/{$setup['property']->code}/holds",
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'cmd-hold', 'X-Guest-IP' => '203.0.113.72'],
    )->assertCreated()->json('token');

    $orderId = (string) $this->postJson("/api/booking/v1/holds/{$holdToken}/payment", [], [
        'Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'cmd-pay',
    ])->assertOk()->json('order_id');

    $this->travel(20)->minutes();
    $this->artisan('booking-engine:maintain expire')->assertSuccessful();
    expect(BookingHold::query()->sole()->status)->toBe(BookingHoldStatus::Expired);

    $this->travel(30)->days();
    $this->artisan('booking-engine:maintain purge')->assertSuccessful();
    expect(BookingHold::query()->sole()->guest_email)->toBeNull();
    $this->travelTo($origin);

    // Pending refund waiting after a transient gateway failure is retried by retry-refunds once Curlec recovers.
    $hold2 = (string) $this->postJson(
        "/api/booking/v1/properties/{$setup['property']->code}/holds",
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        ['Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'cmd-hold-2', 'X-Guest-IP' => '203.0.113.72'],
    )->assertCreated()->json('token');
    $orderId2 = (string) $this->postJson("/api/booking/v1/holds/{$hold2}/payment", [], [
        'Authorization' => 'Bearer '.$setup['token'], 'Idempotency-Key' => 'cmd-pay-2',
    ])->assertOk()->json('order_id');
    [$raw, $webhookHeaders] = BookingFixture::webhook(PaymentMode::Test, 'order.paid', [
        'payload' => [
            'order' => ['entity' => ['id' => $orderId2]],
            'payment' => ['entity' => ['id' => 'pay_cmd2', 'order_id' => $orderId2, 'amount' => 40000, 'currency' => 'MYR', 'status' => 'captured', 'captured' => true]],
        ],
    ], 'evt_cmd2');
    $this->call('POST', '/webhooks/curlec/test', [], [], [], $webhookHeaders, $raw)->assertOk();

    $setup['gateway']->refundFailure = new CurlecRequestFailed('timeout');
    app(RequestOnlineRefund::class)(null, GatewayPayment::query()->where('order_id', $orderId2)->sole(), [], '100.00', 'cmd-rfnd');
    expect(GatewayRefund::query()->sole()->status)->toBe(GatewayRefundStatus::Pending);

    $setup['gateway']->refundFailure = null;
    $this->artisan('booking-engine:maintain retry-refunds')->assertSuccessful();
    expect(GatewayRefund::query()->sole()->gateway_refund_id)->toBeNull();

    $this->travel(16)->minutes();
    $this->artisan('booking-engine:maintain retry-refunds')->assertSuccessful();
    expect(GatewayRefund::query()->sole()->gateway_refund_id)->toBe('rfnd_1')
        ->and($orderId)->toBe('order_1');

    $this->artisan('booking-engine:maintain invalid-task')->assertExitCode(2);

    // Microsite client already exists from BookingFixture; create fails cleanly, --replace rotates tokens.
    $this->artisan('booking-engine:create-microsite-client')->assertFailed();
    $oldCount = $setup['client']->tokens()->count();
    $this->artisan('booking-engine:create-microsite-client --replace')->assertSuccessful();
    expect($setup['client']->tokens()->count())->toBe(1)
        ->and($oldCount)->toBeGreaterThanOrEqual(1);
});
