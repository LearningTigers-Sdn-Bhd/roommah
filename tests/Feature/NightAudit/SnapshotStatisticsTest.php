<?php

declare(strict_types=1);

use App\Actions\NightAudit\RunNightAudit;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Reservations\UnitStatus;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use App\Services\FrontDesk\Performance\AuditedDailyStatsProvider;
use App\Services\NightAudit\StatisticsCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('real snapshot reconciles actual rooms, paid nights, revenue and dashboard history', function (bool $free): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $date = $ctx['businessDate']->date;
    $history = app(AuditedDailyStatsProvider::class);
    expect($history->earliestDate($property))->toBeNull();
    $ctx['ratePlan']->update(['is_complimentary' => $free]);
    FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn, nightlyRate: $free ? '0.00' : '200.00');
    $audit = app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    expect($audit->status)->toBe(AuditStatus::Completed);
    $key = ['property_id' => $property->id, 'business_date' => '2026-06-10'];
    $this->assertDatabaseHas('daily_statistics', $key + ['rooms_sold' => 1, 'rooms_available' => 2, 'occupancy' => '50.00', 'complimentary_sold' => (int) $free, 'adr' => $free ? '0.00' : '200.00', 'revpar' => $free ? '0.00' : '100.00']);
    $this->assertDatabaseHas('daily_room_type_statistics', $key + ['room_type_id' => $ctx['roomType']->id, 'sold' => 1, 'available' => 2]);
    $rows = $history->forRange($property, $date->subDay(), $date->addDay());
    expect(array_keys($rows))->toBe(['2026-06-10'])
        ->and($rows['2026-06-10']->paidSoldUnits)->toBe($free ? 0 : 1)
        ->and($history->earliestDate($property)?->toDateString())->toBe('2026-06-10')
        ->and($history->forRange(FrontDeskTestHelper::setupProperty()['property'], $date, $date))->toBe([]);
    if (! $free) {
        $this->assertDatabaseHas('daily_revenue', $key + ['amount' => '200.00', 'line_count' => 1]);
    }
    expect(fn () => DB::transaction(fn () => DB::table('daily_statistics')->where($key)->update(['rooms_sold' => 0])))->toThrow(QueryException::class);
})->with([false, true]);

test('failed snapshot rolls back every breakdown and resumes without duplicating charges', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($property);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn);
    DB::statement('ALTER TABLE daily_room_type_statistics ADD CONSTRAINT simulate_failure CHECK (sold = 0)');
    $run = app(RunNightAudit::class);
    $failed = $run($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    expect($failed->status)->toBe(AuditStatus::Failed);
    foreach (['daily_statistics', 'daily_revenue', 'daily_room_type_statistics'] as $table) {
        $this->assertDatabaseMissing($table, ['property_id' => $property->id]);
    }
    DB::statement('ALTER TABLE daily_room_type_statistics DROP CONSTRAINT simulate_failure');
    $resumed = $run($property, $ctx['businessDate']->id, AuditTrigger::Manual, $actor, resumeAttempt: $failed->attempt);
    expect($resumed->status)->toBe(AuditStatus::Completed)
        ->and(DB::table('daily_revenue')->where('property_id', $property->id)->where('amount', '200.00')->sole()->line_count)->toBe(1);
});

test('bed blocks, mixed inventory, actual type, event corrections and negative revenue reconcile', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $date = $ctx['businessDate']->date;
    $type = RoomType::factory()->for($p)->create(['sell_unit' => 'bed']);
    $room = Room::factory()->for($p)->for($type)->create();
    [$bed,$blocked] = Bed::factory()->for($room)->count(2)->create();
    RoomBlock::factory()->for($p)->for($room)->create(['bed_id' => $blocked->id, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-11']);
    $unit = FrontDeskTestHelper::createOvernightUnit($p, $type, $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', bed: $bed, status: UnitStatus::CheckedIn)['unit'];
    foreach (['unit_checked_in', 'unit_check_in_undone', 'unit_checked_in', 'unit_checked_out', 'unit_check_out_undone'] as $event) {
        activity()->event('reservation.'.$event)->withProperties(['business_date' => '2026-06-10', 'reservation_unit_id' => $unit->id])
            ->tap(fn ($log) => $log->property_id = $p->id)->log('audit fixture');
    }
    $calc = app(StatisticsCalculator::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $result = $calc->forDate($p, $date, '-10.00', '45.50');
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($result['totals'])->toMatchArray(['beds_sold' => 1, 'rooms_sold' => 0, 'beds_available' => 1, 'rooms_available' => 2, 'occupancy' => '33.33', 'adr' => '-10.00', 'revpar' => '-3.33', 'day_use_revenue' => '45.50', 'arrivals' => 1, 'departures' => 0])
        ->and($result['roomTypes'][$type->id])->toBe(['available' => 1, 'sold' => 1]);
    Room::factory()->for($p)->for($ctx['roomType'])->count(10)->create();
    DB::enableQueryLog();
    DB::flushQueryLog();
    $calc->forDate($p, $date, '0.00', '0.00');
    expect(DB::getQueryLog())->toHaveCount($count);
    DB::disableQueryLog();
});
