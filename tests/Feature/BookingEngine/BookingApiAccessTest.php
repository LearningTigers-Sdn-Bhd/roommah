<?php

declare(strict_types=1);

use App\Enums\Payments\PaymentMode;
use App\Models\BookingEngine\BookingHold;
use App\Models\BookingEngine\BookingReturnAddress;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\BookingEngine\BookingFixture;

function bookingApiHeaders(string $token): array
{
    return ['Authorization' => 'Bearer '.$token];
}

function bookingHoldRequest(string $code, array $body, string $token, ?string $key = null, array $extra = []): TestResponse
{
    return test()->postJson(
        "/api/booking/v1/properties/{$code}/holds",
        $body,
        [...bookingApiHeaders($token), ...($key === null ? [] : ['Idempotency-Key' => $key]), ...$extra],
    );
}

test('a request without a token answers 401 in the shared error shape', function (): void {
    BookingFixture::make();

    $this->getJson('/api/booking/v1/properties')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthorized');
});

test('a staff session never stands in for an API token', function (): void {
    BookingFixture::make();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/booking/v1/properties')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthorized');
});

test('a token reaches only the abilities of its client type', function (): void {
    $setup = BookingFixture::make(mode: 'api-only');

    $this->getJson('/api/booking/v1/properties', bookingApiHeaders($setup['token']))
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthorized');

    $this->getJson("/api/booking/v1/properties/{$setup['property']->code}", bookingApiHeaders($setup['token']))
        ->assertOk()
        ->assertJsonPath('code', $setup['property']->code);
});

test('a revoked client or an expired token answers 401', function (): void {
    $setup = BookingFixture::make();

    $setup['client']->update(['revoked_at' => now()]);
    $this->getJson('/api/booking/v1/properties', bookingApiHeaders($setup['token']))->assertStatus(401);

    $setup['client']->update(['revoked_at' => null]);
    $setup['client']->tokens()->update(['expires_at' => now()->subMinute()]);
    $this->getJson('/api/booking/v1/properties', bookingApiHeaders($setup['token']))->assertStatus(401);
});

test('a token cannot read another property', function (): void {
    $other = BookingFixture::make(mode: 'api-only');
    $token = $other['token'];

    $this->getJson("/api/booking/v1/properties/{$other['property']->code}", bookingApiHeaders($token))->assertOk();

    $third = BookingFixture::make(mode: 'api-only');
    $this->getJson("/api/booking/v1/properties/{$third['property']->code}", bookingApiHeaders($token))
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'property_not_found');
});

test('a property whose flag is off, or a microsite that is not published, is not reached', function (): void {
    $unpublished = BookingFixture::make(published: false);
    $this->getJson('/api/booking/v1/properties', bookingApiHeaders($unpublished['token']))->assertOk()->assertExactJson([]);

    $flaggedOff = BookingFixture::make(live: true);
    $this->getJson('/api/booking/v1/properties', bookingApiHeaders($flaggedOff['token']))->assertOk()->assertExactJson([]);
});

test('every money-moving write requires an idempotency key', function (): void {
    $setup = BookingFixture::make();

    bookingHoldRequest($setup['property']->code, BookingFixture::holdPayload($setup['roomType'], $setup['plan']), $setup['token'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'idempotency_key_required');
});

test('the same key with the same body replays the first answer', function (): void {
    $setup = BookingFixture::make();
    $body = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);

    $first = bookingHoldRequest($setup['property']->code, $body, $setup['token'], 'key-1', ['X-Guest-IP' => '203.0.113.1'])->assertCreated();
    $second = bookingHoldRequest($setup['property']->code, $body, $setup['token'], 'key-1', ['X-Guest-IP' => '203.0.113.1'])
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json('token'))->toBe($first->json('token'))
        ->and(BookingHold::query()->count())->toBe(1);
});

test('the same key with another body answers 409 and writes nothing', function (): void {
    $setup = BookingFixture::make();
    $body = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);

    bookingHoldRequest($setup['property']->code, $body, $setup['token'], 'key-2', ['X-Guest-IP' => '203.0.113.2'])->assertCreated();

    $changed = $body;
    $changed['guest']['name'] = 'Another Guest';

    bookingHoldRequest($setup['property']->code, $changed, $setup['token'], 'key-2', ['X-Guest-IP' => '203.0.113.2'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'idempotency_key_reused');

    expect(BookingHold::query()->count())->toBe(1);
});

test('a forwarded guest IP is trusted only from a microsite token', function (): void {
    $microsite = BookingFixture::make();
    $payload = BookingFixture::holdPayload($microsite['roomType'], $microsite['plan']);

    bookingHoldRequest($microsite['property']->code, $payload, $microsite['token'], 'ip-1', ['X-Guest-IP' => '203.0.113.9'])->assertCreated();
    expect(BookingHold::query()->where('property_id', $microsite['property']->id)->sole()->guest_ip_hash)->not->toBeNull();

    $apiOnly = BookingFixture::make(mode: 'api-only');

    bookingHoldRequest($apiOnly['property']->code, BookingFixture::holdPayload($apiOnly['roomType'], $apiOnly['plan']), $apiOnly['token'], 'ip-2', ['X-Guest-IP' => '203.0.113.9'])->assertCreated();
    expect(BookingHold::query()->where('property_id', $apiOnly['property']->id)->sole()->guest_ip_hash)->toBeNull();
});

test('reusing an idempotency key with different validated query input answers 409', function (): void {
    $setup = BookingFixture::make();
    $body = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);
    unset($body['total']);
    $path = "/api/booking/v1/properties/{$setup['property']->code}/holds";
    $headers = [...bookingApiHeaders($setup['token']), 'Idempotency-Key' => 'query-key', 'X-Guest-IP' => '203.0.113.1'];

    $this->postJson($path.'?total=400.00', $body, $headers)->assertCreated();
    $this->postJson($path.'?total=450.00', $body, $headers)->assertConflict()->assertJsonPath('error.code', 'idempotency_key_reused');

    expect(BookingHold::query()->count())->toBe(1);
});

test('a microsite hold without a valid guest IP is refused', function (): void {
    $setup = BookingFixture::make();

    bookingHoldRequest($setup['property']->code, BookingFixture::holdPayload($setup['roomType'], $setup['plan']), $setup['token'], 'ip-3')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'guest_ip_required');
});

test('failed authentication is throttled', function (): void {
    BookingFixture::make();

    for ($attempt = 0; $attempt < 120; $attempt++) {
        $this->getJson('/api/booking/v1/properties', ['Authorization' => 'Bearer wrong'])->assertStatus(401);
    }

    $this->getJson('/api/booking/v1/properties', ['Authorization' => 'Bearer wrong'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');
});

test('SEC-06: payment start and online cancellation also require idempotency keys and return 409 on body mismatch', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    $holdToken = (string) bookingHoldRequest(
        $setup['property']->code,
        BookingFixture::holdPayload($setup['roomType'], $setup['plan']),
        $setup['token'],
        'sec06-hold',
        ['X-Guest-IP' => '203.0.113.61'],
    )->assertCreated()->json('token');

    $this->postJson("/api/booking/v1/holds/{$holdToken}/payment", [], bookingApiHeaders($setup['token']))
        ->assertUnprocessable()->assertJsonPath('error.code', 'idempotency_key_required');

    $apiOnly = BookingFixture::make(mode: 'api-only');
    $apiHoldToken = (string) bookingHoldRequest(
        $apiOnly['property']->code,
        BookingFixture::holdPayload($apiOnly['roomType'], $apiOnly['plan']),
        $apiOnly['token'],
        'sec06-api-hold',
    )->assertCreated()->json('token');
    BookingReturnAddress::factory()->for($apiOnly['property'])->create(['url' => 'https://a.example.com/1']);
    BookingReturnAddress::factory()->for($apiOnly['property'])->create(['url' => 'https://a.example.com/2']);

    $this->postJson("/api/booking/v1/holds/{$apiHoldToken}/payment", ['return_url' => 'https://a.example.com/1'], [...bookingApiHeaders($apiOnly['token']), 'Idempotency-Key' => 'sec06-pay'])
        ->assertOk();
    $this->postJson("/api/booking/v1/holds/{$apiHoldToken}/payment", ['return_url' => 'https://a.example.com/2'], [...bookingApiHeaders($apiOnly['token']), 'Idempotency-Key' => 'sec06-pay'])
        ->assertConflict()->assertJsonPath('error.code', 'idempotency_key_reused');

    // Also confirm a booking and check cancellation idempotency requirement & 409 conflict.
    $orderId = (string) $this->postJson("/api/booking/v1/holds/{$holdToken}/payment", [], [...bookingApiHeaders($setup['token']), 'Idempotency-Key' => 'sec06-micro-pay'])
        ->assertOk()->json('order_id');
    [$raw, $webhookHeaders] = BookingFixture::webhook(PaymentMode::Test, 'order.paid', [
        'payload' => [
            'order' => ['entity' => ['id' => $orderId]],
            'payment' => ['entity' => ['id' => 'pay_sec06', 'order_id' => $orderId, 'amount' => 40000, 'currency' => 'MYR', 'status' => 'captured', 'captured' => true]],
        ],
    ], 'evt_sec06');
    $this->call('POST', '/webhooks/curlec/test', [], [], [], $webhookHeaders, $raw)->assertOk();

    $cancelUrl = "/api/booking/v1/bookings/{$holdToken}/cancellation";
    $this->postJson($cancelUrl, ['expected_refund' => '400.00'], bookingApiHeaders($setup['token']))
        ->assertUnprocessable()->assertJsonPath('error.code', 'idempotency_key_required');
    $this->postJson($cancelUrl, ['expected_refund' => '400.00'], [...bookingApiHeaders($setup['token']), 'Idempotency-Key' => 'sec06-cancel'])
        ->assertOk();
    $this->postJson($cancelUrl, ['expected_refund' => '200.00'], [...bookingApiHeaders($setup['token']), 'Idempotency-Key' => 'sec06-cancel'])
        ->assertConflict()->assertJsonPath('error.code', 'idempotency_key_reused');
});

test('SEC-10: unhandled exceptions and AuthenticationException on /api/* render the shared JSON error shape', function (): void {
    Route::get('/api/_test/unauth', static fn () => throw new AuthenticationException('Unauthenticated.'));
    Route::get('/api/_test/crash', static fn () => throw new RuntimeException('secret database details'));

    $this->getJson('/api/_test/unauth')
        ->assertStatus(401)
        ->assertExactJson(['error' => ['code' => 'unauthenticated', 'message' => 'Sign in to continue.']]);

    $this->getJson('/api/_test/crash')
        ->assertStatus(500)
        ->assertExactJson(['error' => ['code' => 'server_error', 'message' => 'The server could not complete this request. Try again later.']])
        ->assertDontSee('secret database details');
});

test('SEC-19: api-only clients cannot bypass booking lookup lockout by spoofing X-Guest-IP', function (): void {
    $setup = BookingFixture::make(mode: 'api-only');
    $url = "/api/booking/v1/properties/{$setup['property']->code}/bookings/find";
    $headers = bookingApiHeaders($setup['token']);

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson($url, ['short_code' => 'NOPE', 'email' => 'a@example.com'], [
            ...$headers,
            'X-Guest-IP' => '198.51.100.'.($attempt + 1),
        ])->assertNotFound();
    }

    $this->postJson($url, ['short_code' => 'NOPE', 'email' => 'a@example.com'], [
        ...$headers,
        'X-Guest-IP' => '198.51.100.250',
    ])->assertTooManyRequests()->assertJsonPath('error.code', 'rate_limited');
});
