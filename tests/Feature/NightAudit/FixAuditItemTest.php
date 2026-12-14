<?php

declare(strict_types=1);

use App\Actions\NightAudit\RunAuditFix;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\NightAudit\AuditFix;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Staff\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\Event;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
});

function auditFixOperator(Property $property): User
{
    $role = Role::query()->create(['property_id' => $property->id, 'name' => 'Audit fix operator', 'guard_name' => 'web']);
    $role->syncPermissions([PermissionEnum::NightAuditRun->value, PermissionEnum::ReservationsManage->value]);

    return PropertyTestHelper::addStaff($property, $role);
}

test('assign fills the in-house stay and refuses a stale repeat', function (): void {
    ['property' => $property, 'roomType' => $type, 'ratePlan' => $rate, 'source' => $source] = FrontDeskTestHelper::setupProperty();
    $actor = auditFixOperator($property);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $type, $rate, $source,
        '2026-06-10', '2026-06-12', status: UnitStatus::CheckedIn)['unit'];
    $fix = app(RunAuditFix::class);

    $result = $fix($property, $actor, $unit->reservation_id, AuditFix::Assign, $unit->id);

    expect($result)->toBe(['processed' => 1, 'refusals' => []])
        ->and($unit->nights()->whereNull('room_id')->exists())->toBeFalse();
    expect($fix($property, $actor, $unit->reservation_id, AuditFix::Assign, $unit->id))
        ->toBe(['processed' => 0, 'refusals' => [$unit->id => 'stale_audit_item']]);
    $this->assertDatabaseHas('activity_log', ['event' => 'reservation.room_assigned', 'subject_id' => $unit->reservation_id, 'causer_id' => $actor->id]);
});

test('no-show uses the policy fee without requiring check-in permission and refuses late arrivals', function (): void {
    ['property' => $property, 'roomType' => $type, 'ratePlan' => $rate, 'source' => $source, 'room101' => $room] = FrontDeskTestHelper::setupProperty();
    $actor = auditFixOperator($property);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $type, $rate, $source, '2026-06-10', '2026-06-11', $room)['unit'];
    $unit->update(['late_arrival_expected' => true]);
    $property->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue->value)->sole()
        ->update(['charge_mode' => PolicyChargeMode::FixedAmount, 'amount' => '40.00']);
    $fix = app(RunAuditFix::class);

    expect($fix($property, $actor, $unit->reservation_id, AuditFix::NoShow, $unit->id))
        ->toBe(['processed' => 0, 'refusals' => [$unit->id => 'stale_audit_item']]);
    expect($unit->refresh()->status)->toBe(UnitStatus::Confirmed);
    $this->assertDatabaseCount('folio_lines', 0);

    $unit->update(['late_arrival_expected' => false]);
    $result = $fix($property, $actor, $unit->reservation_id, AuditFix::NoShow);

    expect($result)->toBe(['processed' => 1, 'refusals' => []])
        ->and($unit->refresh()->status)->toBe(UnitStatus::NoShow)
        ->and($unit->nights()->sole()->room_id)->toBeNull();
    $fee = FolioLine::query()->where('property_id', $property->id)->where('idempotency_key', 'like', 'no_show:'.$unit->id.':%')->whereNull('parent_line_id')->sole();
    expect($fee->amount)->toBe('40.00')->and($fee->user_id)->toBe($actor->id);
});

test('bulk extend advances only overnight stays departing on the open date', function (): void {
    ['property' => $property, 'roomType' => $type, 'ratePlan' => $rate, 'source' => $source, 'room101' => $room] = FrontDeskTestHelper::setupProperty();
    BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-09']);
    $actor = auditFixOperator($property);
    $eligible = FrontDeskTestHelper::createOvernightUnit($property, $type, $rate, $source,
        '2026-06-09', '2026-06-10', $room, status: UnitStatus::CheckedIn)['unit'];
    $siblings = ReservationUnit::factory()->for($property)->for($eligible->reservation)->for($type)->for($rate)->checkedIn();
    $past = $siblings->create(['arrival_date' => '2026-06-08', 'departure_date' => '2026-06-09']);
    $dayUse = $siblings->dayUse('2026-06-10')->create();

    $result = app(RunAuditFix::class)($property, $actor, $eligible->reservation_id, AuditFix::ExtendOneNight);

    expect($result)->toBe(['processed' => 1, 'refusals' => [$past->id => 'departure_date_passed', $dayUse->id => 'day_use_not_extended']]);
    expect($eligible->refresh()->departure_date->toDateString())->toBe('2026-06-11')
        ->and($eligible->nights()->where('date', '2026-06-10')->sole()->room_id)->toBe($room->id)
        ->and($past->refresh()->departure_date->toDateString())->toBe('2026-06-09')
        ->and($dayUse->refresh()->departure_date->toDateString())->toBe('2026-06-10');
    $this->assertDatabaseHas('activity_log', ['event' => 'reservation.unit_dates_changed', 'subject_id' => $eligible->reservation_id, 'causer_id' => $actor->id]);
});

test('fix refuses a replaced business date rather than applying work intended for the old date', function (): void {
    ['property' => $property, 'businessDate' => $date, 'roomType' => $type, 'ratePlan' => $rate, 'source' => $source] = FrontDeskTestHelper::setupProperty();
    $actor = auditFixOperator($property);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $type, $rate, $source, '2026-06-10', '2026-06-12')['unit'];
    Event::listen(TransactionBeginning::class, static function () use ($property, $date): void {
        $date->update(['status' => BusinessDateStatus::Closed, 'closed_at' => now()]);
        BusinessDate::factory()->for($property)->create(['date' => '2026-06-11']);
    });

    try {
        expect(fn () => app(RunAuditFix::class)($property, $actor, $unit->reservation_id, AuditFix::NoShow, $unit->id))
            ->toThrow(function (ActionRefused $refusal): void {
                expect($refusal->errorCode)->toBe('stale_business_date')->and($refusal->status)->toBe(409);
            });
    } finally {
        Event::forget(TransactionBeginning::class);
    }

    expect($unit->refresh()->status)->toBe(UnitStatus::Confirmed);
    $this->assertDatabaseCount('folio_lines', 0);
});

test('fix actions reject foreign reservation and unit IDs and enforce both permissions', function (): void {
    ['property' => $property, 'roomType' => $type, 'ratePlan' => $rate, 'source' => $source] = FrontDeskTestHelper::setupProperty();
    $actor = auditFixOperator($property);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $auditOnly = Role::query()->create(['property_id' => $property->id, 'name' => 'Night audit only', 'guard_name' => 'web']);
    $auditOnly->syncPermissions(PermissionEnum::NightAuditRun->value);
    $auditor = PropertyTestHelper::addStaff($property, $auditOnly);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $type, $rate, $source, '2026-06-10', '2026-06-11')['unit'];
    $otherUnit = FrontDeskTestHelper::createOvernightUnit($property, $type, $rate, $source, '2026-06-10', '2026-06-11')['unit'];
    $foreign = PropertyTestHelper::createProperty(live: true);
    $foreignOwner = PropertyTestHelper::addStaff($foreign);
    $fix = app(RunAuditFix::class);

    expect(fn () => $fix($foreign, $foreignOwner, $unit->reservation_id, AuditFix::NoShow))->toThrow(ModelNotFoundException::class);
    expect(fn () => $fix($property, $actor, $unit->reservation_id, AuditFix::NoShow, $otherUnit->id))->toThrow(ModelNotFoundException::class);
    foreach ([$frontDesk, $auditor] as $unauthorized) {
        expect(fn () => $fix($property, $unauthorized, $unit->reservation_id, AuditFix::NoShow))->toThrow(function (ActionRefused $refusal): void {
            expect($refusal->errorCode)->toBe('audit_forbidden')->and($refusal->status)->toBe(403);
        });
    }
    expect($unit->refresh()->status)->toBe(UnitStatus::Confirmed)
        ->and($otherUnit->refresh()->status)->toBe(UnitStatus::Confirmed);
});
