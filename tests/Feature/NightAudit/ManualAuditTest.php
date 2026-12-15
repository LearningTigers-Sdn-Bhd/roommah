<?php

declare(strict_types=1);

use App\Actions\NightAudit\ClaimBusinessDate;
use App\Actions\NightAudit\RunNightAudit;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Jobs\NightAudit\RunNightAuditJob;
use App\Models\BusinessDates\BusinessDate;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\NightAudit\AuditLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AuditSnapshotProbe;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

function auditUri(Property $property, string $path = ''): string
{
    return '/p/'.$property->code.'/night-audit'.$path;
}

function auditOperator(Property $property): User
{
    $role = Role::query()->create(['name' => 'Audit operator', 'guard_name' => 'web', 'property_id' => $property->id]);
    setPermissionsTeamId($property->id);
    $role->givePermissionTo(PermissionEnum::NightAuditRun->value);

    return PropertyTestHelper::addStaff($property, $role);
}

test('the staff audit page shows only the selected property and the operator’s permitted actions', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $other = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $this->travelTo(CarbonImmutable::parse('2026-06-11 01:00', 'Asia/Kuala_Lumpur'));
    FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', status: UnitStatus::CheckedIn);

    $this->actingAs(auditOperator($p))->get(auditUri($p, '/panel'))->assertInertia(fn ($page) => $page
        ->component('night-audit/panel')->where('panel.business_date.id', $ctx['businessDate']->id)
        ->where('panel.status', 'blocked')->where('panel.can_force', false)
        ->where('panel.groups.0.entries.0.allowed_actions', []));
    $this->get(auditUri($other['property'], '/panel'))->assertNotFound();
});

test('the sheet and run gate use property midnight even when an Owner forces', function (): void {
    AuditSnapshotProbe::bind();
    Queue::fake([RunNightAuditJob::class]);
    $ctx = FrontDeskTestHelper::setupProperty();
    $owner = PropertyTestHelper::addStaff($ctx['property']);
    $uri = auditUri($ctx['property']);
    $request = ['business_date_id' => $ctx['businessDate']->id, 'force' => true, 'reason' => 'Cutover confirmed by operations'];
    $this->travelTo(CarbonImmutable::parse('2026-06-10 15:59:59', 'UTC'));

    $this->actingAs($owner)->getJson($uri)->assertOk()->assertJsonPath('status', 'not_ended')->assertJsonPath('can_force', false);
    $this->postJson($uri.'/run', $request)->assertUnprocessable()->assertJsonPath('error.code', 'business_date_not_ended');
    Queue::assertNotPushed(RunNightAuditJob::class);
    $this->travel(1)->seconds();
    $this->postJson($uri.'/run', $request)->assertAccepted()->assertJsonPath('business_date_id', $ctx['businessDate']->id);
    Queue::assertPushed(RunNightAuditJob::class, fn (RunNightAuditJob $job): bool => $job->actorId === $owner->id
        && $job->businessDateId === $ctx['businessDate']->id && $job->force && $job->reason === $request['reason']);
    expect($ctx['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Open);
});

test('blockers require authorized force and a nonblank reason; queued work checks again', function (): void {
    AuditSnapshotProbe::bind();
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $owner = PropertyTestHelper::addStaff($p);
    $operator = auditOperator($p);
    $uri = auditUri($p, '/run');
    $id = $ctx['businessDate']->id;
    $this->travelTo(CarbonImmutable::parse('2026-06-11 01:00', 'Asia/Kuala_Lumpur'));
    FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', status: UnitStatus::CheckedIn);

    $this->actingAs($operator)->postJson($uri, ['business_date_id' => $id])->assertUnprocessable()->assertJsonPath('error.code', 'blocked_by_readiness');
    $this->postJson($uri, ['business_date_id' => $id, 'force' => true, 'reason' => 'not authorized'])->assertForbidden();
    $this->actingAs($owner);
    foreach (['', " \t\n"] as $reason) {
        $this->postJson($uri, ['business_date_id' => $id, 'force' => true, 'reason' => $reason])->assertUnprocessable()->assertJsonPath('error.code', 'reason_required');
    }
    $job = new RunNightAuditJob($p->id, $id, AuditTrigger::Manual, $operator->id, true, 'unauthorized queued force');
    $job->handle(app(RunNightAudit::class));
    expect($ctx['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Open);

    $this->postJson($uri, ['business_date_id' => $id, 'force' => true, 'reason' => '  Room assignment pending  '])->assertAccepted();
    $audit = NightAudit::query()->where('property_id', $p->id)->sole();
    expect($audit->status)->toBe(AuditStatus::Completed)->and($audit->forced)->toBeTrue()
        ->and($audit->force_reason)->toBe('Room assignment pending')->and($audit->run_by)->toBe($owner->id);
    $this->getJson(auditUri($p))->assertOk()->assertJsonPath('previous_result.id', $audit->id)->assertJsonMissingPath('previous_result.owner_token');
});

test('a warning does not block sequential catch-up, but the job never picks up the next date', function (): void {
    AuditSnapshotProbe::bind();
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($p);
    FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11');
    $this->travelTo(CarbonImmutable::parse('2026-06-12 01:00', 'Asia/Kuala_Lumpur'));
    $uri = auditUri($p);
    $date = $ctx['businessDate'];
    $this->actingAs($actor)->getJson($uri)->assertJsonPath('blocker_count', 0)->assertJsonPath('warning_count', 1);
    $this->postJson($uri.'/run', ['business_date_id' => $date->id])->assertAccepted();
    (new RunNightAuditJob($p->id, $date->id, AuditTrigger::Manual, $actor->id))->handle(app(RunNightAudit::class));
    $next = $p->businessDates()->current()->sole();
    expect($next->date->toDateString())->toBe('2026-06-11')->and($p->businessDates()->count())->toBe(2);
    $this->postJson($uri.'/run', ['business_date_id' => $next->id])->assertAccepted();
    $today = $p->businessDates()->current()->sole();
    $this->postJson($uri.'/run', ['business_date_id' => $today->id])->assertUnprocessable()->assertJsonPath('error.code', 'business_date_not_ended');
    expect($today->date->toDateString())->toBe('2026-06-12');
});

test('a failed audit resumes explicitly without reapplying readiness', function (): void {
    AuditSnapshotProbe::bind();
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($p);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 01:00', 'Asia/Kuala_Lumpur'));
    $audit = app(ClaimBusinessDate::class)($p, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    $audit->update(['status' => AuditStatus::Failed]);
    FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', status: UnitStatus::CheckedIn);
    $this->actingAs($actor)->getJson(auditUri($p))->assertJsonPath('audit.status', 'failed')->assertJsonPath('can_resume', true);
    $this->postJson(auditUri($p, '/run'), ['business_date_id' => $audit->business_date_id, 'resume_attempt' => 1])->assertAccepted();
    expect($audit->fresh()->status)->toBe(AuditStatus::Completed)->and($audit->fresh()->attempt)->toBe(2);
});

test('run requests reject malformed data before dispatch and foreign business dates return 404', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $other = FrontDeskTestHelper::setupProperty();
    $uri = auditUri($ctx['property'], '/run');
    $id = $ctx['businessDate']->id;
    $this->actingAs(PropertyTestHelper::addStaff($ctx['property']));

    foreach ([['business_date_id' => '99999999999999999999999'], ['business_date_id' => ['1']], ['force' => []], ['reason' => ['reason']], ['resume_attempt' => '1e100']] as $input) {
        $this->postJson($uri, $input + ['business_date_id' => $id])->assertUnprocessable()->assertJsonValidationErrors(array_keys($input));
    }
    $this->postJson($uri, ['business_date_id' => $other['businessDate']->id])->assertNotFound();
});

test('every audit endpoint requires night-audit.run', function (string $method, string $path): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');
    $this->actingAs(PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::FrontDesk));
    $this->json($method, auditUri($ctx['property'], str_replace(':reservation', (string) $stay['reservation']->id, $path)))->assertForbidden();
})->with([['GET', ''], ['GET', '/panel'], ['POST', '/run'], ['GET', '/results/1'], ['POST', '/reservations/:reservation/fix'], ['POST', '/exceptions/1/retry'], ['POST', '/exceptions/1/dismiss']]);

test('audit settings use existing authorized settings and enum and time validation', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $uri = '/p/'.$property->code.'/settings/general';
    $fields = ['auto_audit_enabled' => true, 'audit_time' => '23:00', 'missed_arrival_policy' => 'mark_no_show', 'overdue_departure_policy' => 'extend_one_night'];
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk))->putJson($uri, $fields)->assertForbidden();
    $this->actingAs(PropertyTestHelper::addStaff($property))->putJson($uri, [
        'auto_audit_enabled' => ['1'], 'audit_time' => '24:00', 'missed_arrival_policy' => 'waive', 'overdue_departure_policy' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors(array_keys($fields));
    $this->put($uri, $fields)->assertRedirect();
    $this->assertDatabaseHas('property_settings', [...$fields, 'property_id' => $property->id]);
});

test('a manual run is refused while a run is already queued for the property', function (): void {
    AuditSnapshotProbe::bind();
    Queue::fake([RunNightAuditJob::class]);
    $ctx = FrontDeskTestHelper::setupProperty();
    $owner = PropertyTestHelper::addStaff($ctx['property']);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    RunNightAuditJob::dispatch($ctx['property']->id, $ctx['businessDate']->id, AuditTrigger::Scheduled);

    $this->actingAs($owner)->postJson(auditUri($ctx['property'], '/run'), [
        'business_date_id' => $ctx['businessDate']->id, 'force' => true, 'reason' => 'Blockers checked by the manager',
    ])->assertConflict()->assertJsonPath('error.code', 'already_running');
    Queue::assertPushed(RunNightAuditJob::class, 1);
    Queue::assertPushed(RunNightAuditJob::class, fn (RunNightAuditJob $job): bool => $job->trigger === AuditTrigger::Scheduled);
});

test('progress and exception links conceal foreign and invalid identifiers', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $other = FrontDeskTestHelper::setupProperty();
    $actor = PropertyTestHelper::addStaff($ctx['property']);
    $foreignAudit = NightAudit::factory()->for($other['property'])->for($other['businessDate'], 'businessDate')->create();
    $foreignException = NightAuditException::factory()->for($foreignAudit, 'audit')->create(['property_id' => $other['property']->id]);
    $this->actingAs($actor);

    foreach (['abc', '999999999999999999999', (string) $foreignAudit->id] as $id) {
        $this->getJson(auditUri($ctx['property'], '/results/'.$id))->assertNotFound();
    }
    foreach (['abc', '999999999999999999999', (string) $foreignException->id] as $id) {
        $this->postJson(auditUri($ctx['property'], '/exceptions/'.$id.'/dismiss'), ['reason' => 'Checked'])->assertNotFound();
        $this->postJson(auditUri($ctx['property'], '/exceptions/'.$id.'/retry'))->assertNotFound();
    }
});

test('the panel distinguishes a held runner lock from an interrupted attempt without writes', function (): void {
    AuditSnapshotProbe::bind();
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 01:00', 'Asia/Kuala_Lumpur'));
    $audit = app(ClaimBusinessDate::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    $this->actingAs($actor);
    app(AuditLock::class)->run($property->id, function () use ($property): void {
        $this->getJson(auditUri($property))->assertOk()->assertJsonPath('status', 'running')->assertJsonPath('can_resume', false);
    });
    $this->getJson(auditUri($property))->assertOk()->assertJsonPath('status', 'interrupted')->assertJsonPath('can_resume', true);
    expect($audit->fresh()->status)->toBe(AuditStatus::Running);
});

test('the next run resolves stale exceptions without removing their history', function (): void {
    AuditSnapshotProbe::bind();
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 01:00', 'Asia/Kuala_Lumpur'));
    $past = BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-09']);
    $previous = NightAudit::factory()->completed()->for($past, 'businessDate')->create();
    $stay = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn);
    $exception = NightAuditException::factory()->for($previous, 'audit')->create([
        'reservation_unit_id' => $stay['unit']->id, 'type' => AuditExceptionType::MissedArrival, 'step' => AuditStep::ResolveMissedArrivals,
    ]);

    $this->actingAs($actor)->getJson(auditUri($property))->assertJsonPath('warning_count', 0);
    expect($exception->fresh()->resolved_at)->toBeNull();
    app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    expect($exception->fresh()->resolved_at)->not->toBeNull()->and($exception->fresh()->resolution_reason)->toBe('stay_status_changed');
});

test('reservation fixes validate fields and do not act for stale or foreign units', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($p);
    $unit = FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', status: UnitStatus::CheckedIn)['unit'];
    $other = FrontDeskTestHelper::setupProperty();
    $foreign = FrontDeskTestHelper::createOvernightUnit($other['property'], $other['roomType'], $other['ratePlan'], $other['source'], '2026-06-10', '2026-06-12')['unit'];
    $uri = auditUri($p, '/reservations/'.$unit->reservation_id.'/fix');
    $this->actingAs($actor)->postJson($uri, ['fix' => ['assign'], 'unit_id' => '1e100'])->assertUnprocessable()->assertJsonValidationErrors(['fix', 'unit_id']);
    $this->postJson(auditUri($p, '/reservations/'.$foreign->reservation_id.'/fix'), ['fix' => 'assign'])->assertNotFound();
    $this->postJson($uri, ['fix' => 'assign', 'unit_id' => $foreign->id])->assertNotFound();
    $this->postJson($uri, ['fix' => 'assign', 'unit_id' => $unit->id])->assertOk()->assertJsonPath('processed', 1);
    $this->postJson($uri, ['fix' => 'assign', 'unit_id' => $unit->id])->assertUnprocessable()->assertJsonPath('refusals.'.$unit->id.'.code', 'stale_audit_item');
});
