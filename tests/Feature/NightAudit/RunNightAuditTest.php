<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\NightAudit\AuditSnapshot;
use App\Actions\NightAudit\ClaimBusinessDate;
use App\Actions\NightAudit\RunNightAudit;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Property\MissedArrivalPolicy;
use App\Enums\Property\OverdueDeparturePolicy;
use App\Enums\Reservations\UnitStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAudit;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Services\NightAudit\AuditOwnership;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

// Slice 1 tests the runner's snapshot contract. Production cannot resolve the runner without a real snapshot writer.
function bindRunnerSnapshot(): void
{
    app()->instance(AuditSnapshot::class, new class implements AuditSnapshot
    {
        private array $written = [];

        public function __invoke(NightAudit $audit, AuditOwnership $owner): void
        {
            $this->written[$audit->id] = $owner->lockForProperty($audit->property_id)->toDateString();
        }

        public function exists(NightAudit $audit): bool
        {
            return ($this->written[$audit->id] ?? null) === $audit->businessDate->date->toDateString();
        }
    });
}

test('manual audit resolves arrivals and departures, posts once and closes the intended date', function (): void {
    bindRunnerSnapshot();
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $property->settings()->update(['missed_arrival_policy' => MissedArrivalPolicy::MarkNoShow, 'overdue_departure_policy' => OverdueDeparturePolicy::ExtendOneNight]);
    $property->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue)->firstOrFail()
        ->update(['charge_mode' => PolicyChargeMode::FixedAmount, 'amount' => '25.00']);
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $make = fn ($a, $d, $room, $status) => FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], $a, $d, $room, status: $status)['unit'];
    $missed = $make('2026-06-10', '2026-06-11', null, UnitStatus::Confirmed);
    $late = $make('2026-06-09', '2026-06-10', null, UnitStatus::Confirmed);
    $late->update(['late_arrival_expected' => true]);
    $overdue = $make('2026-06-09', '2026-06-10', $ctx['room101'], UnitStatus::CheckedIn);
    $checkedOut = $make('2026-06-10', '2026-06-11', $ctx['room102'], UnitStatus::CheckedIn);
    expect(app(PostRoomCharges::class)(null, $checkedOut, $ctx['businessDate']->date)->isRefused())->toBeFalse();
    $checkedOut->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => now()])->save();
    $addOn = UnitAddOn::factory()->for($overdue, 'reservationUnit')->for(ChargeItem::factory()->for($property))->create(['service_date' => '2026-06-10']);

    $audit = app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    $lines = FolioLine::query()->where('property_id', $property->id);
    expect($audit->status)->toBe(AuditStatus::Completed)
        ->and($audit->steps()->orderBy('id')->get()->pluck('step')->all())->toBe(AuditStep::cases())
        ->and($ctx['businessDate']->fresh()->closed_by)->toBe($actor->id)
        ->and($property->businessDates()->current()->sole()->date->toDateString())->toBe('2026-06-11')
        ->and($missed->fresh()->status)->toBe(UnitStatus::NoShow)
        ->and($late->fresh()->status)->toBe(UnitStatus::Confirmed)
        ->and($overdue->fresh()->departure_date->toDateString())->toBe('2026-06-11')
        ->and((clone $lines)->where('idempotency_key', 'like', 'no_show:'.$missed->id.':%')->whereNull('parent_line_id')->sole()->amount)->toBe('25.00')
        ->and((clone $lines)->where('idempotency_key', 'like', 'night:%')->whereNull('parent_line_id')->count())->toBe(2)
        ->and($addOn->fresh()->folioLine->posting_date->toDateString())->toBe('2026-06-10');
});

test('a systemic exception in the second item leaves the first committed and resumes from its checkpoint', function (AuditStep $failedStep): void {
    bindRunnerSnapshot();
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $item = ChargeItem::factory()->for($property)->create();
    $keys = [];

    foreach ([$ctx['room101'], $ctx['room102']] as $room) {
        $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $room, status: UnitStatus::CheckedIn)['unit'];
        $addOn = UnitAddOn::factory()->for($unit, 'reservationUnit')->for($item)->create(['service_date' => '2026-06-10']);
        $keys[] = $failedStep === AuditStep::PostRoomCharges ? 'night:'.$unit->nights()->sole()->id : 'addon:'.$addOn->id;
    }

    $run = app(RunNightAudit::class);
    $event = 'eloquent.creating: '.FolioLine::class;
    Event::listen($event, static function (FolioLine $line) use ($keys): void {
        if ($line->idempotency_key === $keys[1]) {
            throw new RuntimeException('Do not disclose sensitive diagnostics.');
        }
    });

    try {
        $failed = $run($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    } finally {
        Event::forget($event);
    }

    $step = $failed->steps()->where('step', $failedStep)->sole();
    $lines = FolioLine::query()->where('property_id', $property->id)->whereIn('idempotency_key', $keys);
    expect($failed->status)->toBe(AuditStatus::Failed)
        ->and($step->status)->toBe(AuditStepStatus::Failed)
        ->and($step->error_message)->toBe('step_failed')
        ->and($step->processed_count)->toBe(1)
        ->and($lines->pluck('idempotency_key')->all())->toBe([$keys[0]])
        ->and($ctx['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Auditing)
        ->and($failed->steps()->where('step', AuditStep::SnapshotStatistics)->exists())->toBeFalse();

    $firstGroup = $lines->sole()->posting_group;
    $complete = $run($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor, resumeAttempt: $failed->attempt);
    expect($complete->id)->toBe($failed->id)
        ->and($complete->attempt)->toBe(2)
        ->and($complete->status)->toBe(AuditStatus::Completed)
        ->and($step->fresh()->processed_count)->toBe(2)
        ->and((clone $lines)->where('idempotency_key', $keys[0])->sole()->posting_group)->toBe($firstGroup)
        ->and($lines->count())->toBe(2);
})->with([AuditStep::PostRoomCharges, AuditStep::PostScheduledAddOns]);

test('a successor write failure rolls back close and resumes without re-running completed steps', function (): void {
    bindRunnerSnapshot();
    $ctx = FrontDeskTestHelper::setupProperty();
    $actor = PropertyTestHelper::addStaff($ctx['property']);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $run = app(RunNightAudit::class);
    $event = 'eloquent.creating: '.BusinessDate::class;
    Event::listen($event, fn () => throw new RuntimeException('successor write failure'));

    try {
        $audit = $run($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    } finally {
        Event::forget($event);
    }

    expect($audit->status)->toBe(AuditStatus::Failed)
        ->and($ctx['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Auditing)
        ->and($ctx['property']->businessDates()->count())->toBe(1);
    $snapshot = $audit->steps()->where('step', AuditStep::SnapshotStatistics)->sole();
    $this->travel(1)->minutes();
    expect($run($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor, resumeAttempt: 1)->status)->toBe(AuditStatus::Completed)
        ->and($snapshot->fresh()->finished_at->equalTo($snapshot->finished_at))->toBeTrue();
});

test('staff recover an interrupted claim only after its worker releases the property lock', function (): void {
    bindRunnerSnapshot();
    $ctx = FrontDeskTestHelper::setupProperty();
    $actor = PropertyTestHelper::addStaff($ctx['property']);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $audit = app(ClaimBusinessDate::class)($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    $resumed = app(RunNightAudit::class)($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor, resumeAttempt: $audit->attempt);
    expect($resumed->id)->toBe($audit->id)
        ->and($resumed->status)->toBe(AuditStatus::Completed)
        ->and(Activity::query()->where('property_id', $audit->property_id)->where('event', 'night-audit.failed')->sole()->properties['code'])->toBe('worker_interrupted');
});

test('a refused charge does not stop another unit or turn a business refusal into a step failure', function (): void {
    bindRunnerSnapshot();
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $first = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn);
    $second = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room102'], status: UnitStatus::CheckedIn);
    /** @var Folio $closed */
    $closed = app(CreateFolio::class)($first['reservation'], $first['unit']);
    $closed->update(['status' => FolioStatus::Closed]);
    $audit = app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    $step = $audit->steps()->where('step', AuditStep::PostRoomCharges)->sole();

    expect($audit->status)->toBe(AuditStatus::Completed)
        ->and($step->processed_count)->toBe(1)
        ->and($step->failed_count)->toBe(1)
        ->and($audit->exceptions()->sole()->message)->toBe('folio_not_open');
    $this->assertDatabaseHas('folio_lines', ['property_id' => $property->id, 'idempotency_key' => 'night:'.$second['unit']->nights()->oldest('date')->firstOrFail()->id]);
});

test('default policy leaves missed arrivals and overdue departures unchanged', function (): void {
    bindRunnerSnapshot();
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $missed = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12')['unit'];
    $overdue = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-09', '2026-06-10', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];

    $audit = app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    expect($audit->status)->toBe(AuditStatus::Completed)
        ->and($missed->fresh()->status)->toBe(UnitStatus::Confirmed)
        ->and($overdue->fresh()->departure_date->toDateString())->toBe('2026-06-10')
        ->and($audit->exceptions()->sole()->message)->toBe('overdue_departure_blocked');
});

test('neither day-use nor departures before the audited date are automatically extended', function (): void {
    bindRunnerSnapshot();
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $property->settings()->update(['overdue_departure_policy' => OverdueDeparturePolicy::ExtendOneNight]);
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $stale = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-08', '2026-06-09', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];
    $dayUse = ReservationUnit::factory()->for($property)->for($stale->reservation)->dayUse()->checkedIn()->create([
        'room_type_id' => $ctx['roomType']->id, 'rate_plan_id' => $ctx['ratePlan']->id,
        'arrival_date' => '2026-06-10', 'departure_date' => '2026-06-10',
    ]);

    $audit = app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    expect($audit->status)->toBe(AuditStatus::Completed)
        ->and($stale->fresh()->departure_date->toDateString())->toBe('2026-06-09')
        ->and($dayUse->fresh()->departure_date->toDateString())->toBe('2026-06-10')
        ->and($dayUse->nights()->count())->toBe(0)
        ->and($audit->exceptions()->orderBy('id')->pluck('message')->all())->toBe(['departure_date_passed', 'day_use_not_extended']);
});
