<?php

declare(strict_types=1);

use App\Actions\DoorLocks\SyncStayPasscodes;
use App\Actions\FrontDesk\AutoAssignRooms;
use App\Actions\FrontDesk\CheckInUnit;
use App\Enums\DoorLocks\PasscodeStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Events\FrontDesk\StayCheckedIn;
use App\Features\DoorLocks;
use App\Integrations\Ttlock\TtlockFailure;
use App\Integrations\Ttlock\TtlockGateway;
use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\DoorLocks\DoorPasscode;
use App\Notifications\DoorLocks\DoorPasscodeNeedsAttention;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\Ttlock\FakeTtlockGateway;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 07:02:32 UTC'));
    Http::preventStrayRequests();
    Notification::fake();
    $this->gateway = new FakeTtlockGateway;
    $this->app->instance(TtlockGateway::class, $this->gateway);
    $this->hotel = FrontDeskTestHelper::setupProperty();
    $this->property = $this->hotel['property'];
    Feature::for($this->property)->activate(DoorLocks::class);
    DoorLockConnection::query()->create([
        'property_id' => $this->property->id, 'username' => 'lock-fixture',
        'access_token' => 'fixture-token', 'refresh_token' => 'fixture-refresh',
        'token_expires_at' => now()->addHour(), 'enabled' => true,
    ]);
    foreach (['room101' => 1001, 'room102' => 1002] as $room => $id) {
        DoorLock::query()->create([
            'property_id' => $this->property->id, 'room_id' => $this->hotel[$room]->id,
            'provider_lock_id' => $id, 'name' => $room, 'has_gateway' => true,
        ]);
    }
    $this->unit = FrontDeskTestHelper::createOvernightUnit(
        $this->property, $this->hotel['roomType'], $this->hotel['ratePlan'], $this->hotel['source'],
        '2026-06-10', '2026-06-12', $this->hotel['room101'], status: UnitStatus::CheckedIn,
    )['unit'];
    $this->unit->forceFill(['departure_time' => '11:00:00'])->save();
    $this->sync = app(SyncStayPasscodes::class);
});

it('issues one encrypted PIN for the actual room and the local stay window despite duplicate or foreign jobs', function (): void {
    $propertyId = $this->property->id;
    ($this->sync)($propertyId, $this->unit->id);
    ($this->sync)($propertyId, $this->unit->id);
    ($this->sync)(PropertyTestHelper::createProperty(live: true)->id, $this->unit->id);

    $pin = DoorPasscode::query()->sole();
    expect($pin->status)->toBe(PasscodeStatus::Active)
        ->and($pin->valid_from->utc()->toDateTimeString())->toBe('2026-06-10 07:02:00')
        ->and($pin->valid_until->utc()->toDateTimeString())->toBe('2026-06-12 03:00:00')
        ->and($pin->getRawOriginal('code'))->not->toBe($pin->code)
        ->and($pin->toArray())->not->toHaveKey('code')
        ->and($this->gateway->passcodes[1001])->toHaveCount(1)
        ->and($this->gateway->passcodes)->not->toHaveKey(1002);
});

it('reconciles a provider timeout after remote issuance without issuing twice', function (): void {
    $this->gateway->afterIssueFailure = new TtlockFailure('Test timeout. Try again.', true);
    expect(($this->sync)($this->property->id, $this->unit->id))->toBeTrue();
    expect(DoorPasscode::query()->sole()->status)->toBe(PasscodeStatus::Failed);
    ($this->sync)($this->property->id, $this->unit->id);

    expect(DoorPasscode::query()->sole()->status)->toBe(PasscodeStatus::Active)
        ->and($this->gateway->passcodes[1001])->toHaveCount(1);
});

it('does not retry a permanent refusal until explicitly requested', function (): void {
    $this->gateway->failures['issue'][] = new TtlockFailure('Lock storage is full. Remove unused credentials.', false);
    expect(($this->sync)($this->property->id, $this->unit->id))->toBeFalse();
    ($this->sync)($this->property->id, $this->unit->id);
    expect(DoorPasscode::query()->sole()->status)->toBe(PasscodeStatus::Failed)
        ->and($this->gateway->passcodes)->toBeEmpty();
    ($this->sync)($this->property->id, $this->unit->id, true);
    expect(DoorPasscode::query()->sole()->status)->toBe(PasscodeStatus::Active);
});

it('revokes before replacing a moved PIN and alerts staff on failed removals', function (): void {
    PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Owner);
    ($this->sync)($this->property->id, $this->unit->id);
    $old = DoorPasscode::query()->sole();
    $this->unit->nights()->update(['room_id' => $this->hotel['room102']->id]);
    $this->gateway->failures['revoke'][] = new TtlockFailure('Gateway unavailable. Check the gateway.', false);
    ($this->sync)($this->property->id, $this->unit->id);

    expect($old->refresh()->status)->toBe(PasscodeStatus::RevocationFailed)
        ->and($this->gateway->passcodes)->not->toHaveKey(1002);
    Notification::assertSentTimes(DoorPasscodeNeedsAttention::class, 1);

    ($this->sync)($this->property->id, $this->unit->id, true);
    expect($old->refresh()->status)->toBe(PasscodeStatus::Revoked)
        ->and($old->code)->toBeNull()
        ->and($this->gateway->passcodes[1002])->toHaveCount(1);
});

it('replaces a changed end time, without leaving a longer PIN at the lock', function (string $end): void {
    ($this->sync)($this->property->id, $this->unit->id);
    $old = DoorPasscode::query()->sole();
    $this->unit->forceFill(['departure_date' => $end])->save();
    ($this->sync)($this->property->id, $this->unit->id);

    expect($old->refresh()->status)->toBe(PasscodeStatus::Revoked)
        ->and(DoorPasscode::query()->where('status', PasscodeStatus::Active)->sole()->valid_until->utc()->toDateTimeString())->toBe($end.' 03:00:00')
        ->and($this->gateway->passcodes[1001])->toHaveCount(1);
})->with(['2026-06-11', '2026-06-13']);

it('cleans up existing credentials and never issues from a delayed job for a departed or undone stay', function (UnitStatus $status): void {
    ($this->sync)($this->property->id, $this->unit->id);
    $this->unit->forceFill(['status' => $status, 'checked_out_at' => $status === UnitStatus::CheckedOut ? now() : null])->save();
    ($this->sync)($this->property->id, $this->unit->id);
    ($this->sync)($this->property->id, $this->unit->id);
    expect(DoorPasscode::query()->sole()->status)->toBe(PasscodeStatus::Revoked);
})->with([UnitStatus::CheckedOut, UnitStatus::Confirmed]);

it('never issues a new PIN for a delayed job on a non-occupied stay', function (UnitStatus $status): void {
    $this->unit->forceFill(['status' => $status, 'checked_out_at' => $status === UnitStatus::CheckedOut ? now() : null])->save();
    ($this->sync)($this->property->id, $this->unit->id);
    expect(DoorPasscode::query()->count())->toBe(0);
})->with([UnitStatus::CheckedOut, UnitStatus::Confirmed, UnitStatus::Cancelled]);

it('queues no provider work from a rolled-back check-in event', function (): void {
    Queue::fake([SyncStayPasscodesJob::class]);
    DB::beginTransaction();
    StayCheckedIn::dispatch($this->property->id, $this->unit->id);
    Queue::assertNotPushed(SyncStayPasscodesJob::class);
    DB::rollBack();
    Queue::assertNotPushed(SyncStayPasscodesJob::class);
    StayCheckedIn::dispatch($this->property->id, $this->unit->id);
    Queue::assertPushed(SyncStayPasscodesJob::class);
});

it('queues a successful check-in without calling the unavailable provider on the desk request', function (): void {
    Queue::fake([SyncStayPasscodesJob::class]);
    $this->unit->forceFill(['status' => UnitStatus::Confirmed, 'checked_in_at' => null])->save();
    $this->gateway->failures['issue'][] = new TtlockFailure('Lock service unavailable. Try again.', true);

    $result = app(CheckInUnit::class)(null, $this->unit);
    expect($result->isRefused())->toBeFalse()
        ->and($this->unit->refresh()->status)->toBe(UnitStatus::CheckedIn)
        ->and(DoorPasscode::query()->count())->toBe(0);
    Queue::assertPushed(SyncStayPasscodesJob::class);
    expect(($this->sync)($this->property->id, $this->unit->id))->toBeTrue()
        ->and(DoorPasscode::query()->sole()->status)->toBe(PasscodeStatus::Failed);
});

it('prefers available gateway-backed rooms, and preserves baseline order when the feature is off', function (): void {
    DoorLock::query()->where('property_id', $this->property->id)->where('room_id', $this->hotel['room101']->id)->update(['has_gateway' => false]);
    $this->unit->forceFill(['status' => UnitStatus::Confirmed, 'checked_in_at' => null])->save();
    $this->unit->nights()->update(['room_id' => null]);
    expect(app(AutoAssignRooms::class)(null, $this->unit)->isRefused())->toBeFalse()
        ->and($this->unit->nights()->firstOrFail()->room_id)->toBe($this->hotel['room102']->id);

    $this->unit->nights()->update(['room_id' => null]);
    Feature::for($this->property)->deactivate(DoorLocks::class);
    expect(app(AutoAssignRooms::class)(null, $this->unit)->isRefused())->toBeFalse()
        ->and($this->unit->nights()->firstOrFail()->room_id)->toBe($this->hotel['room101']->id);
});
it('expires a credential at property departure even if checkout has not run', function (): void {
    ($this->sync)($this->property->id, $this->unit->id);
    $this->travelTo(CarbonImmutable::parse('2026-06-12 03:00:00 UTC'));
    ($this->sync)($this->property->id, $this->unit->id);
    $pin = DoorPasscode::query()->sole();
    expect($pin->status)->toBe(PasscodeStatus::Expired)->and($pin->code)->toBeNull();
});
