<?php

declare(strict_types=1);

use App\Actions\DoorLocks\SyncStayPasscodes;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\SelfCheckIn\CheckInGuestStay;
use App\Actions\SelfCheckIn\IssueStayLink;
use App\Actions\SelfCheckIn\OpenStayAccess;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Features\DoorLocks;
use App\Features\SelfCheckIn;
use App\Integrations\Ttlock\TtlockFailure;
use App\Integrations\Ttlock\TtlockGateway;
use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Tests\Support\AuditRace;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\Ttlock\FakeTtlockGateway;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 07:00:00 UTC'));
    Http::preventStrayRequests();
    Notification::fake();
    $this->hotel = FrontDeskTestHelper::setupProperty();
    $this->property = $this->hotel['property'];
    $this->property->settings()->update(['card_required_for_check_in' => false, 'check_in_time' => '15:00:00']);
    RegistrationCardFieldSetting::factory()->for($this->property)->create([
        'field' => RegistrationCardField::IdentityDocument, 'visibility' => FieldVisibility::Optional, 'position' => 1,
    ]);
    Feature::for($this->property)->activate(SelfCheckIn::class);
    $this->stay = FrontDeskTestHelper::createOvernightUnit(
        $this->property, $this->hotel['roomType'], $this->hotel['ratePlan'], $this->hotel['source'],
        '2026-06-10', '2026-06-12', $this->hotel['room101'],
    );
    $this->stay['guest']->update(['email' => 'arrival-guest@example.test']);
    $this->postJson(route('self-check-in.access', $this->property), [
        'short_code' => $this->stay['reservation']->short_code, 'email' => 'arrival-guest@example.test',
    ])->assertOk();
});

it('checks in at the local boundary and repeats without a second transition', function (): void {
    $url = route('self-check-in.check-in', $this->property);
    $this->travelTo(CarbonImmutable::parse('2026-06-10 06:59:59 UTC'));
    $this->postJson($url)->assertConflict()->assertJsonPath('error.code', 'arrival_too_early');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 07:00:00 UTC'));
    $this->postJson($url)->assertOk()->assertJsonPath('checkedIn', true);
    $unit = $this->stay['unit']->refresh();
    expect($unit->status)->toBe(UnitStatus::CheckedIn);
    $this->travel(1)->minute();
    $this->postJson($url)->assertOk()->assertJsonPath('checkedIn', true);
    expect($unit->refresh()->checked_in_at?->toDateTimeString())->toBe('2026-06-10 07:00:00');
});

it('refuses a dirty assigned room and selects a ready room when auto-assignment is allowed', function (): void {
    $unit = $this->stay['unit'];
    RoomStatus::query()->where('room_id', $this->hotel['room101']->id)->update(['status' => HousekeepingStatus::Dirty]);
    $url = route('self-check-in.check-in', $this->property);
    $this->getJson(route('self-check-in.eligibility', $this->property))
        ->assertOk()->assertJsonPath('eligible', false)->assertJsonPath('reason', 'room_not_ready');
    $this->postJson($url)->assertConflict()->assertJsonPath('error.code', 'room_not_ready');
    expect($unit->refresh()->status)->toBe(UnitStatus::Confirmed);
    $unit->nights()->update(['room_id' => null]);
    $this->getJson(route('self-check-in.eligibility', $this->property))->assertOk()->assertJsonPath('eligible', true);
    $this->postJson($url)->assertOk();
    expect($unit->nights()->where('date', '2026-06-10')->firstOrFail()->room_id)->toBe($this->hotel['room102']->id);
});

it('withholds PINs through an outage and after a move, unpaid deposit, or departure', function (): void {
    $property = $this->property;
    $unit = $this->stay['unit'];
    $gateway = new FakeTtlockGateway;
    $this->app->instance(TtlockGateway::class, $gateway);
    Queue::fake([SyncStayPasscodesJob::class]);
    Feature::for($property)->activate(DoorLocks::class);
    DoorLockConnection::query()->create([
        'property_id' => $property->id, 'username' => 'fixture', 'access_token' => 'access-fixture',
        'refresh_token' => 'refresh-fixture', 'token_expires_at' => now()->addDays(7), 'enabled' => true,
    ]);
    foreach (['room101' => 301, 'room102' => 302] as $room => $id) {
        DoorLock::query()->create([
            'property_id' => $property->id, 'room_id' => $this->hotel[$room]->id, 'provider_lock_id' => $id,
            'name' => $room, 'has_gateway' => true,
        ]);
    }
    $pin = route('self-check-in.pin', $property);
    $retry = $pin.'/retry';
    Feature::for($property)->deactivate(DoorLocks::class);
    $this->getJson($pin)->assertNotFound();
    $this->postJson($retry)->assertNotFound();
    Feature::for($property)->activate(DoorLocks::class);
    $this->postJson($retry)->assertConflict();
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'unavailable')->assertJsonPath('code', null);
    $this->postJson(route('self-check-in.check-in', $property))->assertOk();
    Queue::assertPushed(SyncStayPasscodesJob::class);
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('code', null);
    $gateway->failures['issue'][] = new TtlockFailure('Lock service temporarily unavailable.', true);
    $sync = app(SyncStayPasscodes::class);
    expect($sync($property->id, $unit->id))->toBeTrue();
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'failed')->assertJsonPath('code', null);
    Queue::fake([SyncStayPasscodesJob::class]);
    $property->settings()->update(['security_deposit_amount' => '100.00']);
    $this->postJson($retry)->assertConflict();
    Queue::assertNotPushed(SyncStayPasscodesJob::class);
    $property->settings()->update(['security_deposit_amount' => '0.00']);
    $this->postJson($retry)->assertAccepted()->assertJsonPath('status', 'pending')->assertJsonMissingPath('code');
    Queue::assertPushed(SyncStayPasscodesJob::class, fn ($job) => $job->propertyId === $property->id && $job->reservationUnitId === $unit->id);
    $this->postJson($retry)->assertAccepted();
    $this->postJson($retry)->assertAccepted();
    $this->postJson($retry)->assertTooManyRequests();
    $sync($property->id, $unit->id);
    $ready = $this->getJson($pin)->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('roomNumber', '101');
    expect($ready->json('code'))->toMatch('/^\d{6}$/');
    expect($ready->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->getJson($pin.'/'.$unit->id)->assertNotFound();

    $unit->nights()->update(['room_id' => $this->hotel['room102']->id]);
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('code', null);
    $sync($property->id, $unit->id);
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('roomNumber', '102');
    $property->settings()->update(['security_deposit_amount' => '100.00']);
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'unavailable')->assertJsonPath('code', null);
    $property->settings()->update(['security_deposit_amount' => '0.00']);
    $this->travelTo(CarbonImmutable::parse('2026-06-12 09:00:00 UTC'));
    $this->getJson($pin)->assertOk()->assertJsonPath('status', 'unavailable')->assertJsonPath('code', null);
    $unit->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => now()])->save();
    $this->getJson($pin)->assertNotFound();
});

it('serializes simultaneous guest and staff check-in without duplicate postings or transitions', function (): void {
    AuditRace::isolated(static function (): void {
        $hotel = FrontDeskTestHelper::setupProperty();
        $property = $hotel['property'];
        $property->settings()->update(['card_required_for_check_in' => false, 'check_in_time' => '15:00:00']);
        RegistrationCardFieldSetting::factory()->for($property)->create([
            'field' => RegistrationCardField::IdentityDocument, 'visibility' => FieldVisibility::Optional, 'position' => 1,
        ]);
        Feature::for($property)->activate(SelfCheckIn::class);
        $stay = FrontDeskTestHelper::createOvernightUnit($property, $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-12', $hotel['room101']);
        $propertyId = $property->id;
        $unitId = $stay['unit']->id;
        $token = app(IssueStayLink::class)($property, $stay['reservation']->id, $unitId, false);
        $grantId = app(OpenStayAccess::class)($property, null, null, $token)->id;

        [$guest, $desk] = AuditRace::run(static function (int $index) use ($propertyId, $unitId, $grantId): string {
            Http::preventStrayRequests();
            Notification::fake();
            if ($index === 0) {
                app(CheckInGuestStay::class)(Property::query()->findOrFail($propertyId), $grantId);

                return 'checked_in';
            }

            $unit = ReservationUnit::query()->where('property_id', $propertyId)->findOrFail($unitId);
            $result = app(CheckInUnit::class)(null, $unit);

            return $result->refusal ?? 'checked_in';
        }, atTransaction: true);

        expect($guest)->toBe('checked_in')->and($desk)->toBeIn(['checked_in', 'invalid_status']);
        expect($stay['unit']->refresh()->status)->toBe(UnitStatus::CheckedIn);
        expect(Activity::query()->where('property_id', $propertyId)->where('event', 'reservation.unit_checked_in')->count())->toBe(1);
    });
});
