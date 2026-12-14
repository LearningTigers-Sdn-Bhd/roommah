<?php

declare(strict_types=1);

use App\Models\BookingEngine\BookingHold;
use App\Models\User;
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
