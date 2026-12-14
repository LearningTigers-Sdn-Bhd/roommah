<?php

declare(strict_types=1);

use App\Data\NightAudit\ReadinessGroup;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\NightAudit\AuditCheck;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStep;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitNight;
use App\Models\Staff\Role;
use App\Services\NightAudit\AuditExceptions;
use App\Services\NightAudit\AuditReadiness;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

function addReadinessLedgerAmount(Folio $folio, string $amount): void
{
    FolioLine::factory()->for($folio)->create([
        'kind' => str_starts_with($amount, '-') ? TransactionKind::Payment : TransactionKind::Charge,
        'amount' => $amount,
        'unit_amount' => $amount,
    ]);
}

test('readiness returns all seven checks grouped by reservation and totals only qualifying folios', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 11)->startOfDay());
    ['property' => $property, 'businessDate' => $date, 'roomType' => $roomType, 'ratePlan' => $ratePlan, 'source' => $source] = FrontDeskTestHelper::setupProperty();
    $actor = PropertyTestHelper::addStaff($property);
    $property->settings->update(['currency' => 'MYR']);
    $property->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue)->firstOrFail()->update([
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::FirstNight,
        'percent' => '25.00',
        'amount' => null,
    ]);

    $unitFactory = ReservationUnit::factory()->state([
        'property_id' => $property->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $ratePlan->id,
        'arrival_date' => '2026-06-09',
        'departure_date' => '2026-06-10',
    ]);
    $dayUseDeparture = $unitFactory->checkedIn()->dayUse('2026-06-10')->create();
    UnitDayUse::factory()->for($dayUseDeparture, 'reservationUnit')->create(['date' => '2026-06-10']);
    $overnightDeparture = $unitFactory->checkedIn()->create();
    $pastDeparture = $unitFactory->checkedIn()->create(['arrival_date' => '2026-06-08', 'departure_date' => '2026-06-09']);
    $unassigned = FrontDeskTestHelper::createOvernightUnit($property, $roomType, $ratePlan, $source, '2026-06-10', '2026-06-12', status: UnitStatus::CheckedIn);

    $arrival = $unitFactory->create(['arrival_date' => '2026-06-08']);
    $extraArrival = $unitFactory->dayUse('2026-06-10')->create(['reservation_id' => $arrival->reservation_id]);
    UnitNight::factory()->for($arrival, 'reservationUnit')->create(['date' => '2026-06-09', 'base_amount' => '300.00', 'amount' => '300.00']);
    UnitNight::factory()->for($arrival, 'reservationUnit')->create(['date' => '2026-06-08']);
    UnitDayUse::factory()->for($extraArrival, 'reservationUnit')->create(['date' => '2026-06-10']);
    $unitFactory->create(['reservation_id' => $arrival->reservation_id, 'late_arrival_expected' => true]);
    $unitFactory->create(['arrival_date' => '2026-06-11', 'departure_date' => '2026-06-12']);

    $checkedOut = $unitFactory->checkedOut()->create();
    $unitFolio = Folio::factory()->forUnit($checkedOut)->create(['number' => 'F-001']);
    $master = Folio::factory()->create(['reservation_id' => $checkedOut->reservation_id, 'number' => 'F-002']);
    $thirdParty = Folio::factory()->thirdParty()->create(['reservation_id' => $checkedOut->reservation_id, 'number' => 'F-003']);
    addReadinessLedgerAmount($master, '1000.10');
    addReadinessLedgerAmount($master, '-50.00');
    addReadinessLedgerAmount($thirdParty, '750.20');

    $noShow = $unitFactory->noShow()->create();
    $creditUnit = Folio::factory()->forUnit($noShow)->create(['number' => 'F-004']);
    $creditMaster = Folio::factory()->create(['reservation_id' => $noShow->reservation_id, 'number' => 'F-005']);
    $noShowPositive = Folio::factory()->thirdParty()->create(['reservation_id' => $noShow->reservation_id]);
    addReadinessLedgerAmount($creditUnit, '-100.04');
    addReadinessLedgerAmount($creditMaster, '-150.06');
    addReadinessLedgerAmount($noShowPositive, '10.00');

    $activeMaster = Folio::factory()->create(['reservation_id' => $arrival->reservation_id]);
    $unitFactory->checkedOut()->create(['reservation_id' => $arrival->reservation_id]);
    addReadinessLedgerAmount($activeMaster, '25.00');
    addReadinessLedgerAmount(Folio::factory()->thirdParty()->closed()->create(['reservation_id' => $checkedOut->reservation_id]), '15.00');
    $foreign = ReservationUnit::factory()->checkedOut()->create();
    addReadinessLedgerAmount(Folio::factory()->create(['reservation_id' => $foreign->reservation_id]), '437.29');

    $earlierDate = BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-09']);
    $earlierAudit = NightAudit::factory()->completed()->for($earlierDate)->create();
    $exception = NightAuditException::factory()->for($earlierAudit, 'audit')->create(['reservation_unit_id' => $checkedOut->id]);

    $groups = app(AuditReadiness::class)->groups($property, $date, $actor);
    $checks = collect($groups)->groupBy(fn (ReadinessGroup $group): string => $group->check->value);

    expect($checks->keys()->all())->toBe(array_column(AuditCheck::cases(), 'value'));
    expect($groups[0]->toArray())->toMatchArray(['reservation_id' => $unassigned['reservation']->id, 'severity' => 'blocker']);
    expect($groups[0]->entries[0]->allowed_actions)->toContain('assign');
    $arrivals = $checks[AuditCheck::ArrivalNotCheckedIn->value]->sole();
    expect($arrivals->entries)->toHaveCount(2);
    expect(array_column($arrivals->entries, 'reservation_unit_id'))->toBe([$arrival->id, $extraArrival->id]);
    expect($arrivals->allowed_actions)->toContain('no-show', 'check-in');
    expect(array_column($arrivals->entries, 'no_show_fee'))->toBe(['50.00', '30.00']);
    expect($arrivals->no_show_fee)->toBe('80.00');
    $departures = $checks[AuditCheck::DepartureNotCheckedOut->value]->keyBy('reservation_id');
    expect($departures[$dayUseDeparture->reservation_id]->detail)->toBe('Day use · ended 14:00');
    expect($departures[$dayUseDeparture->reservation_id]->allowed_actions)->not->toContain('extend');
    expect($departures[$pastDeparture->reservation_id]->allowed_actions)->not->toContain('extend');
    expect($departures[$overnightDeparture->reservation_id]->allowed_actions)->toContain('extend', 'check-out');
    expect($checks[AuditCheck::FolioOpenAfterCheckOut->value]->sole()->entries[0]->folio_id)->toBe($unitFolio->id);
    $owed = $checks[AuditCheck::MasterNotBilled->value]->sole();
    expect($owed->amount)->toBe('1700.30');
    expect($owed->detail)->toBe('Master F-002, Third party F-003 · MYR 1,700.30 owed');
    expect($owed->allowed_actions)->toBe(['open_folio']);
    $refund = $checks[AuditCheck::MoneyHeldOnClosedBooking->value]->sole();
    expect($refund->amount)->toBe('250.10');
    expect($refund->detail)->toBe('MYR 250.10 to refund · Unit F-004, Master F-005');
    $carried = $checks[AuditCheck::CarriedException->value]->sole();
    expect($carried->entries[0]->exception_id)->toBe($exception->id);
    expect($carried->allowed_actions)->toContain('retry', 'dismiss');
    expect(json_encode($groups))->not->toContain('Aisha Rahman');
    expect(app(AuditReadiness::class)->groups($property, BusinessDate::factory()->create(), $actor))->toBe([]);

    $role = Role::query()->create(['name' => 'Readiness operator', 'guard_name' => 'web', 'property_id' => $property->id]);
    $role->givePermissionTo(PermissionEnum::NightAuditRun->value);
    $operator = PropertyTestHelper::addStaff($property, $role);
    $readonly = collect(app(AuditReadiness::class)->groups($property, $date, $operator));
    expect($readonly->firstWhere('check', AuditCheck::ArrivalNotCheckedIn)->allowed_actions)->toBe([]);
    expect($readonly->firstWhere('check', AuditCheck::ArrivalNotCheckedIn)->no_show_fee)->toBeNull();
    expect($readonly->firstWhere('check', AuditCheck::CarriedException)->allowed_actions)->toBe(['dismiss']);
});

test('readiness counts each live carried exception and hides stale, resolved, current and unlinked exceptions without writing', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 11)->startOfDay());
    $property = PropertyTestHelper::createProperty(live: true);
    $actor = PropertyTestHelper::addStaff($property);
    $date = BusinessDate::factory()->for($property)->create(['date' => '2026-06-10']);
    $earlier = BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-09']);
    $old = NightAudit::factory()->completed()->for($earlier)->create();
    $current = NightAudit::factory()->for($date)->create();
    $unit = ReservationUnit::factory()->checkedOut()->for($property)->create();
    $otherUnit = ReservationUnit::factory()->checkedOut()->for($property)->create(['reservation_id' => $unit->reservation_id]);
    $issues = NightAuditException::factory()->for($old, 'audit');
    $room = $issues->create(['reservation_unit_id' => $unit->id]);
    $addOn = $issues->create([
        'reservation_unit_id' => $unit->id,
        'add_on_id' => 101,
        'step' => AuditStep::PostScheduledAddOns,
        'type' => AuditExceptionType::AddOn,
        'message' => 'Internal diagnostics must not escape',
    ]);
    $secondRoom = $issues->create(['reservation_unit_id' => $otherUnit->id]);
    $arrival = $issues->create([
        'reservation_unit_id' => $unit->id,
        'step' => AuditStep::ResolveMissedArrivals,
        'type' => AuditExceptionType::MissedArrival,
    ]);
    $departure = $issues->create([
        'reservation_unit_id' => $unit->id,
        'step' => AuditStep::ResolveOverdueDepartures,
        'type' => AuditExceptionType::OverdueDeparture,
    ]);
    $issues->resolved()->create(['reservation_unit_id' => $unit->id, 'step' => AuditStep::UpdateRoomStatuses]);
    $issues->create();
    NightAuditException::factory()->for($current, 'audit')->create(['reservation_unit_id' => $unit->id]);
    NightAuditException::factory()->for(NightAudit::factory()->completed()->create(), 'audit')->create();

    app(AuditReadiness::class)->groups($property, $date, $actor);
    $property->unsetRelation('settings');
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $groups = app(AuditReadiness::class)->groups($property, $date, $actor);
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($groups)->toHaveCount(1);
    expect($groups[0]->detail)->toBe('3 issues on 2 units');
    expect(array_column($groups[0]->entries, 'exception_id'))->toBe([$room->id, $addOn->id, $secondRoom->id]);
    expect(array_column($groups[0]->entries, 'audit_date'))->toBe(['2026-06-09', '2026-06-09', '2026-06-09']);
    expect($groups[0]->entries[1]->exception_code)->toBe('unexpected_error');
    expect($groups[0]->entries[1]->allowed_actions)->not->toContain('retry');
    expect($groups[0]->allowed_actions)->toBe(['open_reservation']);
    expect(collect($queries)->every(fn (array $query): bool => str_starts_with($query['query'], 'select ')))->toBeTrue();

    $laterUnit = ReservationUnit::factory()->checkedOut()->for($property)->create(['reservation_id' => $unit->reservation_id]);
    $issues->create(['reservation_unit_id' => $laterUnit->id]);
    app(AuditReadiness::class)->groups($property, $date, $actor);
    $property->unsetRelation('settings');
    DB::enableQueryLog();
    try {
        $expanded = app(AuditReadiness::class)->groups($property, $date, $actor);
        $expandedQueries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect($expanded[0]->detail)->toBe('4 issues on 3 units');
    expect($expandedQueries)->toHaveCount(count($queries));
    expect(app(AuditExceptions::class)->stale($property->id)->orderBy('id')->pluck('id')->all())->toBe([$arrival->id, $departure->id]);
    expect($arrival->refresh()->resolved_at)->toBeNull();
    expect($departure->refresh()->resolved_at)->toBeNull();
});
