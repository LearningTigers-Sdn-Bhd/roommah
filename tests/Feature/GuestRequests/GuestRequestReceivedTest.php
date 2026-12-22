<?php

declare(strict_types=1);

use App\Features\SelfCheckIn;
use App\Http\Middleware\RequireStayAccess;
use App\Models\Notifications\PropertyDatabaseNotification;
use App\Models\Reservations\ReservationUnit;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

test('a request from the stay page tells the property staff and keeps the guest text out', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(SelfCheckIn::class);
    $staff = PropertyTestHelper::addStaff($property);
    PropertyTestHelper::addStaff($other);
    $stay = ReservationUnit::factory()->for($property)->checkedIn()->create();
    $grant = BookingPreCheckInToken::query()->create([
        'property_id' => $property->id, 'reservation_unit_id' => $stay->id,
        'token_hash' => hash('sha256', fake()->uuid()), 'redeemed_at' => now(), 'expires_at' => now()->addHour(),
    ]);

    $this->withSession([RequireStayAccess::sessionKey($property) => $grant->id])
        ->postJson(route('self-check-in.requests.store', $property), ['type' => 'housekeeping', 'details' => 'Call me on 0123456789'])
        ->assertSuccessful();

    $notice = PropertyDatabaseNotification::query()->where('type', 'guest_request_received')->sole();
    expect($notice->notifiable_id)->toBe($staff->id)
        ->and($notice->property_id)->toBe($property->id)
        ->and(json_encode($notice->data))->not->toContain('0123456789');
});
