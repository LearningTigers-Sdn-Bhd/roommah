<?php

declare(strict_types=1);

use App\Actions\DoorLocks\SyncStayPasscodes;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Actions\SelfCheckIn\CreateWalkInHold;
use App\Data\BookingEngine\NewBookingHoldData;
use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Enums\Payments\PaymentMode;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Rooms\HousekeepingStatus;
use App\Features\DoorLocks;
use App\Features\SelfCheckIn;
use App\Features\WalkInBooking;
use App\Integrations\Ttlock\TtlockFailure;
use App\Integrations\Ttlock\TtlockGateway;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Rooms\RoomStatus;
use App\Services\SelfCheckIn\WalkInAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;
use Tests\Support\AuditRace;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\Ttlock\FakeTtlockGateway;

it('denies every walk-in route when only self check-in is enabled', function (): void {
    $property = BookingFixture::make()['property'];
    Feature::for($property)->activate(SelfCheckIn::class);
    Feature::for($property)->deactivate(WalkInBooking::class);
    foreach (['search', 'hold', 'payment'] as $action) {
        $this->postJson(route('self-check-in.walk-in.'.$action, $property))->assertNotFound();
    }
    $this->getJson(route('self-check-in.walk-in.status', $property))->assertNotFound();
    $this->deleteJson(route('self-check-in.walk-in.release', $property))->assertNotFound();
});

it('quotes the ready last room, refuses price tampering, and confirms one paid walk-in', function (): void {
    Http::preventStrayRequests();
    Notification::fake();
    $fixture = BookingFixture::make(rooms: 1);
    $property = $fixture['property'];
    Feature::for($property)->activate(SelfCheckIn::class);
    Feature::for($property)->activate(WalkInBooking::class);
    RoomStatus::query()->where('room_id', $property->rooms()->firstOrFail()->id)->update(['status' => HousekeepingStatus::Clean]);
    $party = ['nights' => 1, 'adults' => 2, 'nationality' => 'MY'];
    $search = route('self-check-in.walk-in.search', $property);
    $hold = route('self-check-in.walk-in.hold', $property);
    $this->postJson($search, $party)->assertOk()->assertJsonPath('offers.0.total', '200.00');
    $details = $party + ['room_type_id' => $fixture['roomType']->id, 'rate_plan_id' => $fixture['plan']->id,
        'name' => 'Test Guest', 'email' => 'walk-in@example.test', 'phone' => '+60123456789'];
    $this->postJson($hold, $details + ['total' => '1.00'])->assertConflict();
    $this->postJson($hold, $details + ['total' => '200.00'])->assertCreated();
    $this->postJson($search, $party)->assertOk()->assertJsonCount(0, 'offers');
    $this->postJson(route('self-check-in.walk-in.payment', $property))->assertOk()->assertJsonPath('orderId', 'order_1');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload('order_1', amount: 20000))->assertOk();
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload('order_1', amount: 20000))->assertOk();
    $this->getJson(route('self-check-in.walk-in.status', $property))->assertOk()->assertJsonPath('status', 'confirmed');
    expect($property->reservations()->count())->toBe(1);
    expect(Payment::query()->count())->toBe(1);
    expect(DB::table('walk_in_holds')->count())->toBe(1);

    $reservation = $property->reservations()->sole();
    $stay = $reservation->units()->sole();
    $this->postJson(route('self-check-in.access', $property), [
        'short_code' => $reservation->short_code, 'email' => 'walk-in@example.test',
    ])->assertOk();
    app(SeedRegistrationTerms::class)($property);
    $this->getJson(route('self-check-in.registration.show', $property))->assertOk()->assertJsonPath('primarySigned', false);
    RegistrationCardFieldSetting::factory()->for($property)->create([
        'field' => RegistrationCardField::IdentityDocument,
        'visibility' => FieldVisibility::Optional,
    ]);
    $property->settings()->update(['auto_assign_rooms' => true, 'card_required_for_check_in' => false]);
    Feature::for($property)->activate(DoorLocks::class);
    $gateway = new FakeTtlockGateway;
    $this->app->instance(TtlockGateway::class, $gateway);
    DoorLockConnection::query()->create([
        'property_id' => $property->id, 'username' => 'fixture', 'access_token' => 'fixture-access',
        'refresh_token' => 'fixture-refresh', 'token_expires_at' => now()->addWeek(), 'enabled' => true,
    ]);
    DoorLock::query()->create([
        'property_id' => $property->id, 'room_id' => $property->rooms()->sole()->id,
        'provider_lock_id' => 77, 'name' => 'Fixture room', 'has_gateway' => true,
    ]);
    $this->postJson(route('self-check-in.check-in', $property))->assertOk();
    $pin = route('self-check-in.pin', $property);
    $gateway->failures['issue'][] = new TtlockFailure('Fixture outage', true);
    $sync = app(SyncStayPasscodes::class);
    expect($sync($property->id, $stay->id))->toBeTrue();
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'failed');
    $sync($property->id, $stay->id);
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'ready');
    $this->travelTo(CarbonImmutable::parse('2026-10-15 03:00:00 UTC'));
    $this->getJson(route('self-check-in.bill', $property))->assertOk();
    $this->postJson(route('self-check-in.checkout', $property))->assertOk();
    $this->getJson($pin)->assertNotFound();
    $sync($property->id, $stay->id);
    expect(DoorPasscode::query()->sole()->code)->toBeNull();
});

it('allocates the final room once across independent walk-in transactions', function (): void {
    AuditRace::isolated(static function (): void {
        $fixture = BookingFixture::make(rooms: 1);
        $property = $fixture['property'];
        Feature::for($property)->activate(WalkInBooking::class);
        RoomStatus::query()->where('room_id', $property->rooms()->sole()->id)->update(['status' => HousekeepingStatus::Clean]);
        $propertyId = $property->id;
        $typeId = $fixture['roomType']->id;
        $planId = $fixture['plan']->id;
        $results = AuditRace::run(static function (int $index) use ($propertyId, $typeId, $planId): string {
            $property = Property::query()->findOrFail($propertyId);
            $day = app(WalkInAvailability::class)->day($property);
            $data = new NewBookingHoldData($day, $day->addDay(), '200.00', 'Guest '.$index,
                "guest{$index}@example.test", '+60123456789', 'MY',
                [new NewBookingHoldLineData($typeId, $planId, 2)], guestIp: '192.0.2.'.($index + 1));
            app(CreateWalkInHold::class)($property, $data);

            return 'held';
        }, atTransaction: true);
        sort($results);
        expect($results)->toBe(['held', 'refused:not_available']);
        expect(DB::table('walk_in_holds')->where('property_id', $propertyId)->count())->toBe(1);
    });
});

it('reserves clean capacity until release when a second room is dirty', function (): void {
    Http::preventStrayRequests();
    Notification::fake();
    $fixture = BookingFixture::make(rooms: 2);
    $property = $fixture['property'];
    Feature::for($property)->activate(SelfCheckIn::class);
    Feature::for($property)->activate(WalkInBooking::class);
    RoomStatus::query()->whereIn('room_id', $property->rooms()->pluck('id'))->update(['status' => HousekeepingStatus::Dirty]);
    RoomStatus::query()->where('room_id', $property->rooms()->firstOrFail()->id)->update(['status' => HousekeepingStatus::Clean]);
    $party = ['nights' => 1, 'adults' => 2, 'nationality' => 'MY'];
    $search = route('self-check-in.walk-in.search', $property);
    $hold = route('self-check-in.walk-in.hold', $property);
    $this->postJson($search, $party)->assertOk()->assertJsonPath('offers.0.total', '200.00');
    $details = $party + ['room_type_id' => $fixture['roomType']->id, 'rate_plan_id' => $fixture['plan']->id,
        'name' => 'Test Guest', 'email' => 'walk-in@example.test', 'phone' => '+60123456789'];
    $this->postJson($hold, $details + ['total' => '1.00'])->assertConflict();
    $this->postJson($hold, $details + ['total' => '200.00'])->assertCreated();
    $this->postJson($search, $party)->assertOk()->assertJsonCount(0, 'offers');
    $this->deleteJson(route('self-check-in.walk-in.release', $property))->assertOk()->assertJsonPath('released', true);
    $this->postJson($search, $party)->assertOk()->assertJsonCount(1, 'offers');
    $this->postJson($hold, $details + ['total' => '200.00'])->assertCreated();
    $this->postJson(route('self-check-in.walk-in.payment', $property))->assertOk();
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload('order_1', amount: 20000))->assertOk();
    $this->getJson(route('self-check-in.walk-in.status', $property))->assertOk()->assertJsonPath('status', 'confirmed');
    $this->postJson($search, $party)->assertOk()->assertJsonCount(0, 'offers');
});
