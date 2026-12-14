<?php

declare(strict_types=1);

use App\Models\Rates\Rate;
use Illuminate\Support\Facades\DB;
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
