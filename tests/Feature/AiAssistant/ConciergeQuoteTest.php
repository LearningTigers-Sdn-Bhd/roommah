<?php

declare(strict_types=1);

use App\Ai\Agents\PropertyAssistant;
use App\Enums\AiAssistant\AiScope;
use App\Features\AiAssistant;
use App\Features\SelfCheckIn;
use App\Models\AiAssistant\ConciergeQuote;
use App\Models\AiAssistant\PropertyAiCredential;
use App\Models\AiAssistant\PropertyAiScope;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Pennant\Feature;
use Tests\Support\BookingEngine\BookingFixture;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

test('a guest can select a server offer, open a private quote link and start existing checkout', function (): void {
    $setup = BookingFixture::make();
    $property = $setup['property'];
    $property->forceFill(['slug' => 'quote-test-property'])->save();
    Feature::for($property)->activate(AiAssistant::class);
    Feature::for($property)->activate(SelfCheckIn::class);
    PropertyAiCredential::factory()->for($property)->create();
    foreach ([AiScope::Concierge, AiScope::RoomQuotes] as $scope) {
        PropertyAiScope::factory()->for($property)->create(['scope' => $scope, 'allowed' => true, 'enabled' => true]);
    }
    config(['booking.site_url' => 'https://booking.example.test']);
    PropertyAssistant::fake([
        new ToolCall('offer', 'CheckRoomsAndPrices', ['arrival_date' => BookingFixture::ARRIVAL, 'departure_date' => BookingFixture::DEPARTURE, 'adults' => 2]),
        'A Deluxe room is available.',
    ])->preventStrayPrompts();
    $cards = $this->postJson(route('ai-assistant.lobby.store', $property), ['message' => 'A room for two please.'])->assertCreated()->json('offers');
    $body = ['arrival' => $cards['arrival'], 'departure' => $cards['departure'], 'adults' => $cards['adults'],
        'room_type_id' => $cards['rooms'][0]['room_type_id'], 'rate_plan_id' => $cards['rooms'][0]['rate_plan_id']];
    $link = $this->postJson(route('ai-assistant.lobby.quotes.store', $property), $body)->assertCreated()->json('url');
    expect($link)->toStartWith('https://booking.example.test/'.$property->slug.'/book?quote=');
    $token = str($link)->after('?quote=')->toString();
    expect(ConciergeQuote::query()->sole()->getRawOriginal('token_hash'))->toBe(hash('sha256', $token));
    $this->assertDatabaseCount('booking_holds', 0);

    $other = BookingFixture::make();
    $checkout = route('api.booking.v1.quotes.show', ['code' => $property->code, 'token' => $token]);
    $headers = ['Authorization' => 'Bearer '.$setup['token']];
    $this->getJson($checkout)->assertUnauthorized();
    $this->getJson(route('api.booking.v1.quotes.show', ['code' => $other['property']->code, 'token' => $token]), $headers)->assertNotFound();
    $this->postJson(route('ai-assistant.lobby.quotes.store', $property), [...$body, 'room_type_id' => $other['roomType']->id])->assertConflict();
    $this->postJson(route('ai-assistant.stay.quotes.store', $property), $body)->assertNotFound();
    $prefill = $this->getJson($checkout, $headers)->assertOk()->assertJsonPath('total', '400.00')->json();
    $payload = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);
    $this->postJson(route('api.booking.v1.holds.store', ['code' => $property->code]), [
        ...$payload, 'arrival' => $prefill['arrival'], 'departure' => $prefill['departure'], 'lines' => $prefill['lines'], 'total' => $prefill['total'],
    ], [...$headers, 'X-Guest-IP' => '192.0.2.42', 'Idempotency-Key' => 'quote-checkout-test'])->assertCreated();
    Feature::for($property)->deactivate(AiAssistant::class);
    $this->getJson($checkout, $headers)->assertNotFound();
    Feature::for($property)->activate(AiAssistant::class);
    $this->travel(30)->minutes();
    $this->getJson($checkout, $headers)->assertNotFound();
});
