<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\NightAudit\DismissAuditException;
use App\Actions\NightAudit\RetryRoomCharge;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Staff\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\AuditRace;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
});

/** @return array{Property, BusinessDate, User, ReservationUnit, NightAuditException} */
function roomChargeExceptionFixture(): array
{
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $ctx['property'];
    $closed = BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-10']);
    $audit = NightAudit::factory()->completed()->for($property)->for($closed, 'businessDate')->create();
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'],
        '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];
    $exception = NightAuditException::factory()->for($property)->for($audit, 'audit')->for($unit, 'unit')->create();

    return [$property, $ctx['businessDate'], PropertyTestHelper::addStaff($property), $unit, $exception];
}

test('retry charges the original night to the writable date for a checked-out stay', function (): void {
    [$property, , $actor, $unit, $exception] = roomChargeExceptionFixture();
    $unit->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => now()])->save();
    $night = $unit->nights()->sole();

    $result = app(RetryRoomCharge::class)($property, $actor, $exception->id);

    expect($result->refusal)->toBeNull()->and($result->replayed)->toBeFalse();
    $this->assertDatabaseHas('folio_lines', [
        'property_id' => $property->id,
        'id' => $result->line()?->id,
        'idempotency_key' => 'night:'.$night->id,
        'source_type' => 'unit_night',
        'source_id' => $night->id,
        'kind' => TransactionKind::Charge->value,
        'posting_date' => '2026-06-11',
        'service_date' => '2026-06-10',
        'user_id' => $actor->id,
        'amount' => '200.00',
    ]);
    expect($exception->refresh()->resolved_by)->toBe($actor->id)->and($exception->resolved_at)->not->toBeNull();
    $log = Activity::query()->where('property_id', $property->id)->where('event', 'reservation.room_charge_retried')->sole();
    expect($log->subject_id)->toBe($unit->reservation_id)
        ->and($log->causer_id)->toBe($actor->id)
        ->and($log->properties['night_audit_exception_id'])->toBe($exception->id);
});

test('an exact original line can resolve an exception without a new posting during audit', function (): void {
    [$property, $date, $actor, $unit, $exception] = roomChargeExceptionFixture();
    $original = app(PostRoomCharges::class)($actor, $unit, CarbonImmutable::parse('2026-06-10'))->line();
    expect($original)->toBeInstanceOf(FolioLine::class);
    $date->update(['status' => BusinessDateStatus::Auditing]);

    $result = app(RetryRoomCharge::class)($property, $actor, $exception->id);

    expect($result->replayed)->toBeTrue()
        ->and($result->line()?->id)->toBe($original->id)
        ->and($exception->refresh()->resolved_by)->toBe($actor->id);
    $this->assertDatabaseCount('folio_lines', 1);
});

test('retry leaves the exception open while audit owns the posting date', function (): void {
    [$property, $date, $actor, , $exception] = roomChargeExceptionFixture();
    $date->update(['status' => BusinessDateStatus::Auditing]);

    $result = app(RetryRoomCharge::class)($property, $actor, $exception->id);

    expect($result->refusal)->toBe('no_business_date')->and($exception->refresh()->resolved_at)->toBeNull();
    $this->assertDatabaseCount('folio_lines', 0);
    $this->assertDatabaseMissing('activity_log', ['property_id' => $property->id, 'event' => 'reservation.room_charge_retried']);
});

test('retry refuses a matching key with mismatched :dataset', function (array $mismatch): void {
    [$property, , $actor, $unit, $exception] = roomChargeExceptionFixture();
    $night = $unit->nights()->sole();
    $folio = app(CreateFolio::class)($unit->reservation, $unit);
    FolioLine::factory()->for($folio)->create($mismatch + [
        'idempotency_key' => 'night:'.$night->id,
        'source_type' => $night->getMorphClass(),
        'source_id' => $night->id,
        'kind' => TransactionKind::Charge,
        'posting_date' => '2026-06-11',
        'service_date' => '2026-06-10',
    ]);

    $result = app(RetryRoomCharge::class)($property, $actor, $exception->id);

    expect($result->refusal)->toBe('idempotency_key_invalid')->and($exception->refresh()->resolved_at)->toBeNull();
    $this->assertDatabaseCount('folio_lines', 1);
    $this->assertDatabaseMissing('activity_log', ['property_id' => $property->id, 'event' => 'reservation.room_charge_retried']);
})->with([
    'source type' => [['source_type' => 'reservation_unit']],
    'source ID' => [['source_id' => PHP_INT_MAX]],
    'kind' => [['kind' => TransactionKind::Adjustment, 'unit_amount' => '-100.00', 'amount' => '-100.00']],
    'service date' => [['service_date' => '2026-06-09']],
]);

test('dismiss without a unit records the actor and reason without posting, and refuses stale repeats', function (): void {
    [$property, , , , $exception] = roomChargeExceptionFixture();
    $exception->update(['reservation_unit_id' => null, 'type' => AuditExceptionType::UnexpectedError]);
    $role = Role::query()->create(['property_id' => $property->id, 'name' => 'Night audit only', 'guard_name' => 'web']);
    $role->syncPermissions(PermissionEnum::NightAuditRun->value);
    $actor = PropertyTestHelper::addStaff($property, $role);
    $dismiss = app(DismissAuditException::class);

    expect(fn () => $dismiss($property, $actor, $exception->id, '   '))->toThrow(function (ActionRefused $refusal): void {
        expect($refusal->errorCode)->toBe('reason_required');
    });
    expect($exception->refresh()->resolved_at)->toBeNull();

    $dismiss($property, $actor, $exception->id, '  Posted manually  ');

    expect($exception->refresh()->resolved_by)->toBe($actor->id)
        ->and($exception->resolved_at)->not->toBeNull()
        ->and($exception->resolution_reason)->toBe('Posted manually');
    expect(fn () => $dismiss($property, $actor, $exception->id, 'Replace the reason'))->toThrow(function (ActionRefused $refusal): void {
        expect($refusal->errorCode)->toBe('exception_not_open');
    });
    $log = Activity::query()->where('property_id', $property->id)->where('event', 'night_audit.exception_dismissed')->sole();
    expect($log->subject_type)->toBe('night_audit_exception')
        ->and($log->subject_id)->toBe($exception->id)
        ->and($log->causer_id)->toBe($actor->id)
        ->and($log->properties['reason'])->toBe('Posted manually')
        ->and($exception->refresh()->resolution_reason)->toBe('Posted manually');
    $this->assertDatabaseCount('folio_lines', 0);
});

test('exception actions enforce property scope and permissions when called directly', function (): void {
    [$property, , , , $exception] = roomChargeExceptionFixture();
    $other = PropertyTestHelper::createProperty(live: true);
    $otherOwner = PropertyTestHelper::addStaff($other);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $auditOnly = Role::query()->create(['property_id' => $property->id, 'name' => 'Night audit only', 'guard_name' => 'web']);
    $auditOnly->syncPermissions(PermissionEnum::NightAuditRun->value);
    $auditor = PropertyTestHelper::addStaff($property, $auditOnly);
    $retry = app(RetryRoomCharge::class);
    $dismiss = app(DismissAuditException::class);

    expect(fn () => $retry($other, $otherOwner, $exception->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $dismiss($other, $otherOwner, $exception->id, 'Handled'))->toThrow(ModelNotFoundException::class);
    foreach ([fn () => $retry($property, $auditor, $exception->id), fn () => $dismiss($property, $frontDesk, $exception->id, 'Handled')] as $attempt) {
        expect($attempt)->toThrow(function (ActionRefused $refusal): void {
            expect($refusal->errorCode)->toBe('audit_forbidden')->and($refusal->status)->toBe(403);
        });
    }
    expect($exception->refresh()->resolved_at)->toBeNull();
    $this->assertDatabaseCount('folio_lines', 0);
});

test('concurrent retry and :dataset resolve the exception exactly once', function (bool $dismissSecond): void {
    AuditRace::isolated(static function () use ($dismissSecond): void {
        [$property, , $actor, $unit, $exception] = roomChargeExceptionFixture();
        $propertyId = $property->id;
        $exceptionId = $exception->id;
        $actors = [$actor->id, PropertyTestHelper::addStaff($property)->id];

        $results = AuditRace::run(static function (int $worker) use ($propertyId, $exceptionId, $actors, $dismissSecond): string {
            $property = Property::query()->findOrFail($propertyId);
            $actor = User::query()->findOrFail($actors[$worker]);

            if ($worker === 1 && $dismissSecond) {
                app(DismissAuditException::class)($property, $actor, $exceptionId, 'Handled separately');

                return 'dismissed';
            }

            $result = app(RetryRoomCharge::class)($property, $actor, $exceptionId);

            return $result->refusal === null ? 'posted' : 'refused:'.$result->refusal;
        }, atTransaction: true);

        $dismissed = $results[1] === 'dismissed';
        if ($dismissSecond) {
            expect($results)->toBe($dismissed ? ['refused:exception_not_retried', 'dismissed'] : ['posted', 'refused:exception_not_open']);
        } else {
            expect($results)->toEqualCanonicalizing(['posted', 'refused:exception_not_retried']);
        }

        $winner = $results[0] === 'posted' ? 0 : 1;
        $line = FolioLine::query()->where('property_id', $propertyId)->where('idempotency_key', 'night:'.$unit->nights()->sole()->id);
        $log = Activity::query()->where('property_id', $propertyId)
            ->whereIn('event', ['reservation.room_charge_retried', 'night_audit.exception_dismissed'])->sole();
        expect($exception->refresh()->resolved_by)->toBe($actors[$winner])
            ->and($exception->resolution_reason)->toBe($dismissed ? 'Handled separately' : null)
            ->and($line->count())->toBe($dismissed ? 0 : 1)
            ->and($log->causer_id)->toBe($actors[$winner])
            ->and($log->event)->toBe($dismissed ? 'night_audit.exception_dismissed' : 'reservation.room_charge_retried');
    });
})->with([
    'retry' => [false],
    'dismiss' => [true],
]);
