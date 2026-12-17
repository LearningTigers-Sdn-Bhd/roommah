<?php

declare(strict_types=1);

use App\Enums\DoorLocks\PasscodeStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\DoorLocks;
use App\Integrations\Ttlock\TtlockFailure;
use App\Integrations\Ttlock\TtlockGateway;
use App\Integrations\Ttlock\TtlockLock;
use App\Integrations\Ttlock\TtlockTokens;
use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;
use Tests\Support\Ttlock\FakeTtlockGateway;

function doorLockStaffConnection(Property $property, bool $enabled = false): DoorLockConnection
{
    return DoorLockConnection::query()->create([
        'property_id' => $property->id,
        'username' => 'property-locks@example.test',
        'access_token' => 'sample-access-secret',
        'refresh_token' => 'sample-refresh-secret',
        'token_expires_at' => now()->addDay(),
        'enabled' => $enabled,
    ]);
}

function doorLockStaffLock(Property $property, int $providerLockId, ?Room $room = null): DoorLock
{
    return DoorLock::query()->create([
        'property_id' => $property->id,
        'room_id' => $room?->id,
        'provider_lock_id' => $providerLockId,
        'name' => 'Guest room lock',
        'battery_percent' => 90,
        'has_gateway' => true,
        'available' => true,
    ]);
}

function doorLockStaffActivePin(DoorLock $lock, ReservationUnit $unit): DoorPasscode
{
    return DoorPasscode::query()->create([
        'property_id' => $unit->property_id,
        'door_lock_id' => $lock->id,
        'reservation_unit_id' => $unit->id,
        'status' => PasscodeStatus::Active,
        'code' => '650826',
        'provider_passcode_id' => 987654321,
        'checked_in_at' => now()->subHour(),
        'valid_from' => now()->subHour(),
        'valid_until' => now()->addDay(),
        'idempotency_key' => Str::uuid()->toString(),
    ]);
}

test('staff settings require authentication, the property feature, membership, and settings permission', function () {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $desk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $otherOwner = PropertyTestHelper::addStaff($other);
    $url = route('property.settings.door-locks.index', $property);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($owner)->get($url)->assertNotFound();
    Feature::for($property)->activate(DoorLocks::class);

    $this->actingAs($otherOwner)->get($url)->assertNotFound();
    $this->actingAs($desk)->get($url)->assertForbidden();
    $this->actingAs($desk)->post(route('property.settings.door-locks.sync', $property))->assertForbidden();
    $this->actingAs($owner)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('property/settings/door-locks')->where('connection', null)->has('locks', 0));
});

test('staff receive scoped inventory and stay summaries without credentials or PIN contents', function () {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(DoorLocks::class);
    doorLockStaffConnection($property);
    doorLockStaffConnection($other);
    $room = Room::factory()->create(['property_id' => $property->id]);
    $lock = doorLockStaffLock($property, 345678901, $room);
    doorLockStaffLock($other, 876543210);
    $unit = ReservationUnit::factory()->checkedIn()->create(['property_id' => $property->id]);
    $pin = doorLockStaffActivePin($lock, $unit);

    $response = $this->actingAs($owner)->get(route('property.settings.door-locks.index', $property))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('connection.username', 'property-locks@example.test')
            ->has('rooms', 1)->where('rooms.0.id', $room->id)
            ->has('locks', 1)->where('locks.0.roomId', $room->id)
            ->where('passcodes.total', 1)->where('passcodes.data.0.id', $pin->id)
            ->where('passcodes.data.0.status', 'active')->where('passcodes.data.0.reservationId', $unit->reservation_id)
            ->where('passcodes.data.0.reservationUnitId', $unit->id));

    expect($response->getContent())->not->toContain('sample-access-secret', 'sample-refresh-secret', '650826', '987654321', '345678901', '876543210');
});

test('connect validates credentials without flashing passwords and reconnects only the same username', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(DoorLocks::class);
    $gateway = new FakeTtlockGateway;
    $this->app->instance(TtlockGateway::class, $gateway);
    $url = route('property.settings.door-locks.connect', $property);
    $page = route('property.settings.door-locks.index', $property);
    $password = 'one-use-password';

    $this->actingAs($owner)->from($page)->post($url, ['password' => $password])
        ->assertRedirect($page)->assertSessionHasErrors(['username'])->assertSessionMissing('_old_input.password');
    $this->assertDatabaseMissing('door_lock_connections', ['property_id' => $property->id]);

    $credentials = ['username' => 'owner@example.test', 'password' => $password];
    $this->post($url, $credentials)->assertRedirect($page);
    $connection = DoorLockConnection::query()->where('property_id', $property->id)->sole();
    expect($connection->access_token)->toBe('fake-access');
    expect($connection->getRawOriginal('access_token'))->not->toBe('fake-access');
    expect($connection->getRawOriginal('refresh_token'))->not->toBe('fake-refresh');
    expect($connection->enabled)->toBeFalse();

    $gateway->tokens = new TtlockTokens('rotated-access', 'rotated-refresh', 3600);
    $room = Room::factory()->create(['property_id' => $property->id]);
    $lock = doorLockStaffLock($property, 1001, $room);
    $this->post($url, $credentials)->assertRedirect($page);
    $this->from($page)->post($url, [...$credentials, 'username' => 'other@example.test'])->assertRedirect($page);

    expect($gateway->signInCalls)->toBe(['owner@example.test', 'owner@example.test']);
    expect($connection->refresh()->access_token)->toBe('rotated-access');
    expect($lock->refresh()->room_id)->toBe($room->id);
    $this->assertDatabaseMissing('door_lock_connections', ['username' => 'other@example.test']);
});

test('sync refreshes expired access, preserves mappings and marks missing locks unavailable; test refreshes inventory', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(DoorLocks::class);
    $gateway = new FakeTtlockGateway;
    $this->app->instance(TtlockGateway::class, $gateway);
    $connection = doorLockStaffConnection($property);
    $connection->update(['token_expires_at' => now()->subMinute()]);
    $room = Room::factory()->create(['property_id' => $property->id]);
    $missing = doorLockStaffLock($property, 1002, $room);
    $gateway->locks = [new TtlockLock(1003, 'New import', 68, true)];
    $page = route('property.settings.door-locks.index', $property);

    $this->actingAs($owner)->post(route('property.settings.door-locks.sync', $property))->assertRedirect($page);

    expect($gateway->refreshCalls)->toBe(['sample-refresh-secret']);
    expect($gateway->lockCalls)->toBe(['fake-renewed-access']);
    expect($missing->refresh()->room_id)->toBe($room->id);
    expect($missing->available)->toBeFalse();
    $this->assertDatabaseHas('door_locks', ['property_id' => $property->id, 'provider_lock_id' => 1003, 'name' => 'New import', 'battery_percent' => 68]);
    expect($connection->refresh()->last_synced_at)->not->toBeNull();

    $gateway->locks = [new TtlockLock(1002, 'Back online', null, false)];
    $this->post(route('property.settings.door-locks.test', $property))->assertRedirect($page);

    $this->assertDatabaseHas('door_locks', ['id' => $missing->id, 'room_id' => $room->id, 'available' => true, 'name' => 'Back online', 'has_gateway' => false, 'battery_percent' => null]);
});

test('a provider failure or cross-property lock collision leaves inventory and last sync unchanged', function () {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(DoorLocks::class);
    $connection = doorLockStaffConnection($property);
    doorLockStaffConnection($other);
    $local = doorLockStaffLock($property, 1004);
    $otherLock = doorLockStaffLock($other, 1005);
    $gateway = new FakeTtlockGateway;
    $gateway->failures['locks'] = [new TtlockFailure('TTLock is temporarily unavailable.', true)];
    $gateway->locks = [new TtlockLock(1006, 'No partial import', 68, true), new TtlockLock(1005, 'Conflicting import', 40, false)];
    $this->app->instance(TtlockGateway::class, $gateway);
    $url = route('property.settings.door-locks.sync', $property);

    $this->actingAs($owner)->postJson($url)->assertUnprocessable()->assertSee('TTLock is temporarily unavailable.');
    $this->postJson($url)->assertUnprocessable()->assertSee('Some TTLock locks are registered elsewhere.');

    $this->assertDatabaseMissing('door_locks', ['provider_lock_id' => 1006]);
    expect($local->refresh()->available)->toBeTrue();
    expect($otherLock->refresh()->battery_percent)->toBe(90);
    expect($connection->refresh()->last_synced_at)->toBeNull();
});

test('mapping rejects other properties, duplicate rooms and changes while a PIN is unresolved', function () {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(DoorLocks::class);
    doorLockStaffConnection($property);
    doorLockStaffConnection($other);
    $room = Room::factory()->create(['property_id' => $property->id]);
    $otherRoom = Room::factory()->create(['property_id' => $other->id]);
    $lock = doorLockStaffLock($property, 1007);
    $second = doorLockStaffLock($property, 1008);
    $foreign = doorLockStaffLock($other, 1009);
    $map = fn (DoorLock $candidate) => route('property.settings.door-locks.map', ['property' => $property, 'doorLock' => $candidate->id]);

    $this->actingAs($owner)->putJson($map($foreign), ['room_id' => $room->id])->assertNotFound();
    $this->putJson($map($lock), ['room_id' => $otherRoom->id])->assertNotFound();
    $this->put($map($lock), ['room_id' => $room->id])->assertRedirect(route('property.settings.door-locks.index', $property));
    $this->putJson($map($second), ['room_id' => $room->id])->assertUnprocessable()->assertJsonValidationErrors('room_id');
    $unit = ReservationUnit::factory()->checkedIn()->create(['property_id' => $property->id]);
    doorLockStaffActivePin($lock, $unit);
    $this->putJson($map($lock), ['room_id' => null])->assertUnprocessable()->assertJsonValidationErrors('room_id');

    expect($lock->refresh()->room_id)->toBe($room->id);
    expect($second->refresh()->room_id)->toBeNull();
    expect($foreign->refresh()->room_id)->toBeNull();
});

test('enabling reconciles checked-in units in mapped rooms, disabling cleans unresolved PINs, and re-enable waits for cleanup', function () {
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(12, 0));
    Queue::fake([SyncStayPasscodesJob::class]);
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(DoorLocks::class);
    $connection = doorLockStaffConnection($property);
    $room = Room::factory()->create(['property_id' => $property->id]);
    $otherRoom = Room::factory()->create(['property_id' => $property->id]);
    $lock = doorLockStaffLock($property, 1010, $room);
    $staying = ReservationUnit::factory()->checkedIn()->create(['property_id' => $property->id]);
    $moved = ReservationUnit::factory()->checkedIn()->create(['property_id' => $property->id]);
    UnitNight::factory()->create(['reservation_unit_id' => $staying->id, 'room_id' => $room->id, 'date' => '2026-12-13']);
    UnitNight::factory()->create(['reservation_unit_id' => $moved->id, 'room_id' => $room->id, 'date' => '2026-12-12']);
    UnitNight::factory()->create(['reservation_unit_id' => $moved->id, 'room_id' => $otherRoom->id, 'date' => '2026-12-13']);
    $url = route('property.settings.door-locks.enabled', $property);
    $page = route('property.settings.door-locks.index', $property);

    $this->actingAs($owner)->put($url, ['enabled' => true])->assertRedirect($page);

    expect($connection->refresh()->enabled)->toBeTrue();
    Queue::assertPushed(SyncStayPasscodesJob::class, fn (SyncStayPasscodesJob $job) => $job->reservationUnitId === $staying->id && ! $job->force);
    Queue::assertNotPushed(SyncStayPasscodesJob::class, fn (SyncStayPasscodesJob $job) => $job->reservationUnitId === $moved->id);

    doorLockStaffActivePin($lock, $moved);
    $this->put($url, ['enabled' => false])->assertRedirect($page);
    $this->putJson($url, ['enabled' => true])->assertUnprocessable();

    expect($connection->refresh()->enabled)->toBeFalse();
    Queue::assertPushed(SyncStayPasscodesJob::class, fn (SyncStayPasscodesJob $job) => $job->reservationUnitId === $moved->id && ! $job->force);
});

test('staff retry queues a forced reconciliation only for a unit in the named reservation and property', function () {
    Queue::fake([SyncStayPasscodesJob::class]);
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(DoorLocks::class);
    $unit = ReservationUnit::factory()->checkedIn()->create(['property_id' => $property->id]);
    $wrongReservation = ReservationUnit::factory()->create(['property_id' => $property->id]);
    $foreign = ReservationUnit::factory()->checkedIn()->create(['property_id' => $other->id]);
    $route = fn (ReservationUnit $reservation, ReservationUnit $target) => route('reservations.units.door-locks.retry', [
        'property' => $property, 'reservation' => $reservation->reservation_id, 'unit' => $target->id,
    ]);

    $this->actingAs($owner)->post($route($foreign, $foreign))->assertNotFound();
    $this->post($route($wrongReservation, $unit))->assertNotFound();
    $this->post(route('reservations.units.door-locks.retry', ['property' => $property, 'reservation' => $unit->reservation_id, 'unit' => '99999999999999999999']))->assertNotFound();
    $this->from(route('property.settings.door-locks.index', $property))->post($route($unit, $unit))->assertRedirect(route('property.settings.door-locks.index', $property));

    Queue::assertPushed(SyncStayPasscodesJob::class, 1);
    Queue::assertPushed(SyncStayPasscodesJob::class, fn (SyncStayPasscodesJob $job) => $job->propertyId === $property->id && $job->reservationUnitId === $unit->id && $job->force);
});

test('only platform admins can turn the feature on or off; feature off disables automatic access', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $admin = User::factory()->admin()->withTwoFactor()->create();
    Queue::fake([SyncStayPasscodesJob::class]);
    $connection = doorLockStaffConnection($property, enabled: true);
    $lock = doorLockStaffLock($property, 1011);
    $unit = ReservationUnit::factory()->checkedIn()->create(['property_id' => $property->id]);
    doorLockStaffActivePin($lock, $unit);
    $url = route('admin.properties.door-locks.feature', $property);
    $show = route('admin.properties.features', $property);

    $this->actingAs($owner)->post($url, ['enabled' => true])->assertNotFound();
    $this->actingAs($admin)->post($url, ['enabled' => true])->assertRedirect($show);
    expect(Feature::for($property)->active(DoorLocks::class))->toBeTrue();
    $this->post($url, ['enabled' => false])->assertRedirect($show);

    expect($connection->refresh()->enabled)->toBeFalse();
    $this->actingAs($owner)->get(route('property.settings.door-locks.index', $property))->assertNotFound();
    Queue::assertPushed(SyncStayPasscodesJob::class, fn (SyncStayPasscodesJob $job) => $job->reservationUnitId === $unit->id);
});
