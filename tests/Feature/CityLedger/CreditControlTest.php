<?php

declare(strict_types=1);

use App\Actions\FrontDesk\CheckInUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Reservations\Reservation;
use App\Services\CityLedger\CreditCheck;
use App\Services\CityLedger\CreditExposure;
use App\Services\Reservations\AgentPaymentSchedule;
use App\Services\Reservations\ReservationCreditGuard;
use Carbon\CarbonImmutable;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
    CityLedgerTestHelper::openBusinessDate($this->property, '2026-10-14');
});

test('a null limit always passes and zero, exact and exceeded limits behave', function (): void {
    $unlimited = CityLedgerTestHelper::company($this->property, ['credit_limit' => null]);
    expect(app(CreditCheck::class)->check($unlimited, '999999.00')->allowed)->toBeTrue();

    $company = CityLedgerTestHelper::company($this->property, ['credit_limit' => '1000.00']);
    expect(app(CreditCheck::class)->check($company, '0.00')->allowed)->toBeTrue()
        ->and(app(CreditCheck::class)->check($company, '1000.00')->allowed)->toBeTrue()
        ->and(app(CreditCheck::class)->check($company, '1000.01')->allowed)->toBeFalse();

    $over = app(CreditCheck::class)->check($company, '1000.01');
    expect($over->overBy)->toBe('0.01');
});

test('open city ledger and open company folios both count once', function (): void {
    $company = CityLedgerTestHelper::company($this->property, ['credit_limit' => '1000.00']);
    CityLedgerTestHelper::invoice($company, ['amount' => '400.00']);
    CityLedgerTestHelper::payment($company, ['amount' => '100.00']);

    $figures = app(CreditExposure::class)->forCompany($company);

    expect($figures['openAr'])->toBe('300.00')
        ->and($figures['openFolios'])->toBe('0.00')
        ->and($figures['exposure'])->toBe('300.00')
        ->and($figures['headroom'])->toBe('700.00');
});

test('a credit override needs the permission and a reason and is logged', function (): void {
    $company = CityLedgerTestHelper::company($this->property, ['credit_limit' => '10.00']);
    CityLedgerTestHelper::invoice($company, ['amount' => '100.00']);

    $frontDesk = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::FrontDesk);
    $reservation = Reservation::factory()->for($this->property)->create([
        'company_id' => $company->id,
        'booker_guest_id' => Guest::factory()->for($this->property)->create()->id,
    ]);

    setPermissionsTeamId($this->property->id);
    $guard = app(ReservationCreditGuard::class);

    expect($guard->check($frontDesk, $reservation, $company, null, 'test'))->toBe(ReservationCreditGuard::REFUSAL_CREDIT_OVERRIDE_NOT_ALLOWED);

    $finance = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Finance);
    expect($guard->check($finance, $reservation, $company, 'VIP booking', 'test'))->toBe(ReservationCreditGuard::REFUSAL_CREDIT_OVERRIDE_NOT_ALLOWED);

    $manager = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Manager);
    expect($guard->check($manager, $reservation, $company, null, 'test'))->toBe(ReservationCreditGuard::REFUSAL_CREDIT_OVERRIDE_REASON_REQUIRED)
        ->and($guard->check($manager, $reservation, $company, 'VIP booking', 'test'))->toBeNull();

    $this->assertDatabaseHas('activity_log', [
        'event' => 'credit.overridden',
        'subject_id' => $company->id,
    ]);
});

test('check-in refuses an unauthorized credit reason before posting and logs an authorized override', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty();
    $property = $ctx['property'];
    $desk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $owner = CityLedgerTestHelper::owner($property);
    $company = CityLedgerTestHelper::company($property, ['credit_limit' => '1.00']);
    CityLedgerTestHelper::invoice($company, ['amount' => '100.00']);
    $stay = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101']);
    $stay['reservation']->forceFill(['company_id' => $company->id])->save();
    $args = [$property, $stay['reservation'], $stay['unit']];
    $url = route('reservations.units.check-in', $args);
    $preview = route('reservations.units.check-in-preview', $args);
    $input = ['credit_override_reason' => 'Manager approval'];
    $this->actingAs($desk)->postJson($preview)->assertJsonPath('creditExceeded', true)->assertJsonPath('canOverrideCredit', false);
    $this->postJson($url, $input)->assertForbidden();
    expect(app(CheckInUnit::class)($desk, $stay['unit'], creditOverrideReason: 'Denied')->isRefused())->toBeTrue();
    $this->actingAs($owner)->postJson($preview)->assertJsonPath('canOverrideCredit', true);
    $this->post($url)->assertSessionHasErrors('credit_override_reason');
    expect($stay['unit']->refresh()->status->value)->toBe('confirmed');
    $this->assertDatabaseMissing('activity_log', ['event' => 'credit.overridden', 'subject_id' => $company->id]);
    $this->post($url, $input)->assertSessionHasNoErrors();
    expect($stay['unit']->refresh()->status->value)->toBe('checked_in');
    $this->assertDatabaseHas('activity_log', ['event' => 'credit.overridden', 'subject_id' => $company->id, 'causer_id' => $owner->id]);
});

test('deposit and balance deadlines follow the property terms in the property time zone', function (): void {
    $schedule = app(AgentPaymentSchedule::class);

    $deadlines = $schedule->deadlines(
        ['percent' => 50, 'hours' => 72, 'days' => 30],
        CarbonImmutable::parse('2026-10-14 20:00', 'Asia/Kuala_Lumpur'),
        CarbonImmutable::parse('2026-12-20'),
        'Asia/Kuala_Lumpur',
        '15:00:00',
    );

    expect($deadlines['deposit_percent'])->toBe(50)
        ->and($deadlines['deposit_due_at']->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d H:i'))->toBe('2026-10-17 20:00')
        ->and($deadlines['full_payment_due_at'])->not->toBeNull();
});

test('a short stay gets one stage at the deposit deadline', function (): void {
    $schedule = app(AgentPaymentSchedule::class);

    $deadlines = $schedule->deadlines(
        ['percent' => 50, 'hours' => 72, 'days' => 30],
        CarbonImmutable::parse('2026-10-14 20:00', 'Asia/Kuala_Lumpur'),
        CarbonImmutable::parse('2026-11-03'),
        'Asia/Kuala_Lumpur',
        '15:00:00',
    );

    expect($deadlines['deposit_percent'])->toBe(100)
        ->and($deadlines['full_payment_due_at'])->toBeNull();
});

test('adding a unit or a night past the limit is refused and rolls back', function (): void {
    $company = CityLedgerTestHelper::company($this->property, ['credit_limit' => '300.00']);
    $stay = CityLedgerTestHelper::sellableStay($this->property);
    $reservation = CityLedgerTestHelper::book($this->owner, $company, $stay['roomType']->id, $stay['plan']->id, $stay['source']->id, '2026-10-21')->reservation;
    $unit = $reservation->units()->sole();

    $this->actingAs($this->owner)
        ->post(route('reservations.units.store', ['property' => $this->property, 'reservation' => $reservation]), [
            'room_type_id' => $stay['roomType']->id,
            'rate_plan_id' => $stay['plan']->id,
            'arrival_date' => '2026-10-20',
            'departure_date' => '2026-10-21',
            'adults' => 1,
        ])->assertSessionHasErrors('credit_override_reason');

    $this->actingAs($this->owner)
        ->put(route('reservations.units.dates', ['property' => $this->property, 'reservation' => $reservation, 'unit' => $unit]), [
            'arrival_date' => '2026-10-20',
            'departure_date' => '2026-10-22',
        ])->assertSessionHasErrors('credit_override_reason');

    expect($reservation->units()->count())->toBe(1)
        ->and($unit->refresh()->departure_date->toDateString())->toBe('2026-10-21');
});
