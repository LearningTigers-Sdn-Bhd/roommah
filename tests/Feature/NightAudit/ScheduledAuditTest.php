<?php

declare(strict_types=1);

use App\Actions\NightAudit\RunNightAudit;
use App\Actions\Notifications\UpdatePropertyNotificationSetting;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Enums\Reservations\UnitStatus;
use App\Jobs\NightAudit\NotifyNightAuditResultJob;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAudit;
use App\Models\Reservations\UnitAddOn;
use App\Notifications\NightAudit\NightAuditResultNotification;
use App\Services\FrontDesk\Performance\AuditedDailyStatsProvider;
use App\Services\NightAudit\DueAudits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('a live property closes seven consecutive local dates automatically with real postings and notifications', function (): void {
    Notification::fake();
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $p->settings()->update(['auto_audit_enabled' => true, 'audit_time' => '02:00']);
    $owner = PropertyTestHelper::addStaff($p);
    $other = PropertyTestHelper::addStaff(FrontDeskTestHelper::setupProperty()['property']);
    $inactive = PropertyTestHelper::addStaff($p);
    $inactive->forceFill(['deactivated_at' => now()])->save();
    $unit = FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-18', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];
    $item = ChargeItem::factory()->for($p)->create();
    $start = CarbonImmutable::parse('2026-06-10 02:00', 'Asia/Kuala_Lumpur');
    for ($i = 0; $i < 7; $i++) {
        $day = $start->addDays($i);
        $date = $day->toDateString();
        $due = $day->addDay();
        $addon = UnitAddOn::factory()->for($unit, 'reservationUnit')->for($item)->create(['service_date' => $date]);
        $this->travelTo($due->subMinute());
        $this->artisan('night-audit:dispatch-scheduled')->assertSuccessful();
        expect($p->businessDates()->current()->sole()->date->toDateString())->toBe($date);
        $this->travelTo($due);
        $this->artisan('night-audit:dispatch-scheduled')->assertSuccessful();
        $this->artisan('night-audit:dispatch-scheduled')->assertSuccessful();
        $key = ['property_id' => $p->id, 'business_date' => $date];
        expect($p->businessDates()->current()->sole()->date->toDateString())->toBe($due->toDateString())
            ->and(NightAudit::query()->where('property_id', $p->id)->where('status', AuditStatus::Completed)->count())->toBe($i + 1)
            ->and($addon->fresh()->folioLine?->posting_date->toDateString())->toBe($date)
            ->and(FolioLine::query()->where('property_id', $p->id)->where('idempotency_key', 'like', 'night:%')->whereNull('parent_line_id')->count())->toBe($i + 1);
        $this->assertDatabaseHas('daily_statistics', $key + ['rooms_sold' => 1, 'rooms_available' => 2, 'room_revenue' => '200.00', 'occupancy' => '50.00']);
        $this->assertDatabaseHas('daily_room_type_statistics', $key + ['room_type_id' => $ctx['roomType']->id, 'sold' => 1]);
        $this->assertDatabaseHas('daily_revenue', $key + ['amount' => '200.00']);
    }
    Notification::assertSentToTimes($owner, NightAuditResultNotification::class, 7);
    Notification::assertSentTo($owner, NightAuditResultNotification::class, fn ($message) => $message->type === NotificationType::NightAuditCompleted && str_contains(implode(' ', $message->lines), '200.00'));
    Notification::assertNotSentTo([$other, $inactive], NightAuditResultNotification::class);
    expect(app(AuditedDailyStatsProvider::class)->forRange($p, $start, $start->addDays(6)))->toHaveCount(7);
});

test('due time is on the following local day across offset changes', function (string $date, string $zone, string $clock, string $expected): void {
    $property = FrontDeskTestHelper::setupProperty()['property'];
    $property->settings->update(['time_zone' => $zone, 'auto_audit_enabled' => true, 'audit_time' => $clock]);
    $due = app(DueAudits::class);
    expect($due->dueAt($property, CarbonImmutable::parse($date))?->utc()->format('Y-m-d H:i'))->toBe($expected);
    $property->settings->update(['auto_audit_enabled' => false]);
    expect($due->dueAt($property, CarbonImmutable::parse($date)))->toBeNull();
})->with([
    ['2026-06-10', 'Asia/Kuching', '23:00', '2026-06-11 15:00'],
    ['2026-06-10', 'Asia/Kuching', '00:00', '2026-06-10 16:00'],
    ['2026-03-07', 'America/New_York', '02:30', '2026-03-08 07:30'],
    ['2026-10-31', 'America/New_York', '01:30', '2026-11-01 05:30'],
]);

test('a failed attempt and later completion retain distinct outcomes even on delayed delivery', function (): void {
    Queue::fake([NotifyNightAuditResultJob::class]);
    Notification::fake();
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($p);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $run = app(RunNightAudit::class);
    $event = 'eloquent.creating: '.BusinessDate::class;
    Event::listen($event, fn () => throw new RuntimeException('private diagnostics'));
    try {
        $failed = $run($p, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    } finally {
        Event::forget($event);
    }
    $run($p, $ctx['businessDate']->id, AuditTrigger::Manual, $actor, resumeAttempt: $failed->attempt);
    $jobs = Queue::pushed(NotifyNightAuditResultJob::class);
    expect($jobs)->toHaveCount(2);
    foreach ($jobs as $job) {
        app()->call([$job, 'handle']);
    }
    Notification::assertSentTo($actor, NightAuditResultNotification::class, fn ($n) => $n->type === NotificationType::NightAuditFailed && str_contains($n->title, 'attempt 1') && ! str_contains(implode(' ', $n->lines), 'private diagnostics'));
    Notification::assertSentTo($actor, NightAuditResultNotification::class, fn ($n) => $n->type === NotificationType::NightAuditCompleted && str_contains($n->title, 'attempt 2'));
});

test('scheduled blockers leave no audit and do not prevent another property closing with exceptions', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $blocked = FrontDeskTestHelper::setupProperty();
    $ready = FrontDeskTestHelper::setupProperty();
    foreach ([$blocked, $ready] as $ctx) {
        $ctx['property']->settings()->update(['auto_audit_enabled' => true, 'audit_time' => '02:00']);
    }
    $p = $ready['property'];
    $owner = PropertyTestHelper::addStaff($p);
    app(UpdatePropertyNotificationSetting::class)($owner, $p, NotificationType::NightAuditExceptions, NotificationChannel::Mail, false);
    $stay = FrontDeskTestHelper::createOvernightUnit($blocked['property'], $blocked['roomType'], $blocked['ratePlan'], $blocked['source'], '2026-06-10', '2026-06-12', status: UnitStatus::CheckedIn)['unit'];
    FrontDeskTestHelper::createOvernightUnit($p, $ready['roomType'], $ready['ratePlan'], $ready['source'], '2026-06-09', '2026-06-10', $ready['room101'], status: UnitStatus::CheckedIn);
    $this->artisan('night-audit:dispatch-scheduled')->assertSuccessful();
    $this->assertDatabaseMissing('night_audits', ['property_id' => $blocked['property']->id]);
    $this->assertDatabaseMissing('folio_lines', ['property_id' => $blocked['property']->id]);
    Notification::assertSentTo($owner, NightAuditResultNotification::class, function ($n) use ($owner) {
        return $n->type === NotificationType::NightAuditExceptions && $n->exceptionCount === 1
            && ! $n->shouldSend($owner, 'mail') && $n->shouldSend($owner, 'database') && str_contains($n->toDatabase($owner)['url'], 'night-audit');
    });
    $stay->nights()->update(['room_id' => $blocked['room101']->id]);
    $this->artisan('night-audit:dispatch-scheduled')->assertSuccessful();
    $this->assertDatabaseHas('night_audits', ['property_id' => $blocked['property']->id, 'status' => 'completed', 'forced' => false]);
});

test('notification transport failure leaves the completed audit and successor intact', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $owner = PropertyTestHelper::addStaff($p);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Transport failure'));
    $audit = app(RunNightAudit::class)($p, $ctx['businessDate']->id, AuditTrigger::Manual, $owner);
    expect($audit->fresh()->status)->toBe(AuditStatus::Completed)
        ->and($p->businessDates()->current()->sole()->date->toDateString())->toBe('2026-06-11');
});
