<?php

declare(strict_types=1);

use App\Enums\Reservations\UnitStatus;
use App\Features\SelfCheckIn;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Payments\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

it('isolates Wi-Fi, requests a refund without posting it, and removes access at checkout', function (): void {
    Http::preventStrayRequests();
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00 UTC'));
    $hotel = FrontDeskTestHelper::setupProperty();
    $property = $hotel['property'];
    Feature::for($property)->activate(SelfCheckIn::class);
    $stay = FrontDeskTestHelper::createOvernightUnit($property, $hotel['roomType'], $hotel['ratePlan'], $hotel['source'],
        '2026-06-09', '2026-06-10', $hotel['room101'], status: UnitStatus::CheckedIn);
    $stay['guest']->update(['email' => 'guest-services@example.test']);
    $information = route('self-check-in.information', $property);
    $this->getJson($information)->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($property))->putJson(route('property.settings.self-check-in.wifi', $property), [
        'ssid' => 'Guest WiFi', 'password' => 'test-network-password', 'active' => true,
    ])->assertNoContent();
    $this->postJson(route('self-check-in.access', $property), [
        'short_code' => $stay['reservation']->short_code, 'email' => 'guest-services@example.test',
    ])->assertOk();
    $this->getJson($information)->assertOk()->assertJsonPath('wifi.0.password', 'test-network-password');
    $refund = route('self-check-in.refund-request', $property);
    $this->postJson($refund, ['details' => 'Review the account.'])->assertCreated();
    $this->postJson($refund, ['details' => 'Review again.'])->assertConflict();
    expect(GuestRequest::query()->sole()->reservation_unit_id)->toBe($stay['unit']->id);
    expect(Payment::query()->count())->toBe(0);
    $checkout = route('self-check-in.checkout', $property);
    $this->postJson($checkout)->assertOk();
    $this->postJson($checkout)->assertNotFound();
    $this->getJson($information)->assertNotFound();
    expect($stay['unit']->refresh()->status)->toBe(UnitStatus::CheckedOut);
});
