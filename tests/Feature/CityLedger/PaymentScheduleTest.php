<?php

declare(strict_types=1);

use App\Actions\CityLedger\SendAgentPaymentReminders;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\CityLedger\AgentPaymentReminder;
use App\Models\Companies\Company;
use App\Models\User;
use App\Notifications\CityLedger\AgentPaymentReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\AuditRace;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PropertyTestHelper;

function payPerBookingReservation(object $test): int
{
    $company = CityLedgerTestHelper::company($test->property, [
        'direct_bill_enabled' => false,
        'payment_schedule_enabled' => true,
        'contact_email' => 'agent@example.test',
    ]);
    $stay = CityLedgerTestHelper::sellableStay($test->property);
    $result = CityLedgerTestHelper::book($test->owner, $company, $stay['roomType']->id, $stay['plan']->id, $stay['source']->id);

    expect($result->isRefused())->toBeFalse();

    return $result->reservation->id;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-14 02:00', 'UTC'));
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
    CityLedgerTestHelper::openBusinessDate($this->property, '2026-10-14');
});

test('a booking is reminded before check-in and a second run sends nothing', function (): void {
    payPerBookingReservation($this);
    Notification::fake();

    expect(app(SendAgentPaymentReminders::class)())->toBe(1)
        ->and(app(SendAgentPaymentReminders::class)())->toBe(0);

    Notification::assertSentOnDemandTimes(AgentPaymentReminderNotification::class, 1);
    $this->actingAs($this->owner)->get(route('finance.city-ledger.payments-due', $this->property))
        ->assertInertia(fn ($page) => $page->where('rows.0.last_reminder', fn ($kind) => str_ends_with($kind, 'schedule'))
            ->where('rows.0.reminded_at', now()->toIso8601String())->has('rows.0.company_id'));
    Notification::assertSentOnDemand(
        AgentPaymentReminderNotification::class,
        fn (AgentPaymentReminderNotification $mail): bool => $mail->kind === 'schedule' && $mail->amountDue === '400.00',
    );

    $this->travelTo(CarbonImmutable::parse('2026-10-18 02:00', 'UTC'));

    expect(app(SendAgentPaymentReminders::class)())->toBe(1)
        ->and(AgentPaymentReminder::query()->pluck('kind')->all())->toEqualCanonicalizing(['schedule', 'overdue']);
});

test('the schedule shows on the reservation page and the follow-up list', function (): void {
    $id = payPerBookingReservation($this);

    $this->actingAs($this->owner)
        ->get(route('reservations.show', ['property' => $this->property, 'reservation' => $id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('paymentSchedule.left', '400.00')
            ->where('paymentSchedule.stages.0.amount', '400.00'));

    $this->actingAs($this->owner)
        ->get(route('finance.city-ledger.payments-due', ['property' => $this->property]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('rows', 1)
            ->where('rows.0.reservation_id', $id)
            ->where('rows.0.amount_due', '400.00'));

    $other = PropertyTestHelper::createProperty(live: true);

    $this->actingAs(CityLedgerTestHelper::owner($other))
        ->get(route('finance.city-ledger.payments-due', ['property' => $other]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows', 0));
});

test('payments due uses the same query count for one and two bookings with different totals', function (): void {
    $company = CityLedgerTestHelper::company($this->property, ['direct_bill_enabled' => false, 'payment_schedule_enabled' => true]);
    $stay = CityLedgerTestHelper::sellableStay($this->property);
    $book = fn (string $end) => CityLedgerTestHelper::book(
        $this->owner, $company, $stay['roomType']->id, $stay['plan']->id, $stay['source']->id, $end,
    );
    $this->actingAs($this->owner);
    $count = function (array $amounts): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('finance.city-ledger.payments-due', ['property' => $this->property]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows', fn ($rows): bool => collect($rows)->pluck('amount_due')->sort()->values()->all() === $amounts));

        return count(DB::getQueryLog());
    };

    $book('2026-10-22');
    $count(['400.00']);
    $one = $count(['400.00']);
    $book('2026-10-21');

    expect($count(['200.00', '400.00']))->toBe($one);
});

test('agent payment terms need the settings permission and are validated', function (): void {
    $route = route('property.settings.agent-payments.update', ['property' => $this->property]);
    $terms = ['agent_deposit_percent' => 30, 'agent_deposit_hours' => 48, 'agent_full_payment_days' => 14];
    $frontDesk = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)->put($route, $terms)->assertForbidden();
    $this->actingAs($this->owner)->put($route, [...$terms, 'agent_deposit_percent' => 101])->assertSessionHasErrors('agent_deposit_percent');
    $this->actingAs($this->owner)->put($route, $terms)->assertRedirect();

    expect($this->property->settings()->firstOrFail()->agent_deposit_percent)->toBe(30);

    $this->actingAs($this->owner)
        ->get(route('property.settings.agent-payments', ['property' => $this->property]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('terms.agent_deposit_hours', 48));
});

test('two affordable bookings cannot both pass the credit limit', function (): void {
    AuditRace::isolated(function (): void {
        $property = PropertyTestHelper::createProperty(live: true);
        $owner = CityLedgerTestHelper::owner($property);
        CityLedgerTestHelper::openBusinessDate($property, '2026-10-14');
        $company = CityLedgerTestHelper::company($property, ['credit_limit' => '500.00']);
        $stay = CityLedgerTestHelper::sellableStay($property);

        $ids = [$owner->id, $company->id, $stay['roomType']->id, $stay['plan']->id, $stay['source']->id];

        $outcomes = AuditRace::run(static function (int $index) use ($ids): string {
            [$ownerId, $companyId, $roomTypeId, $planId, $sourceId] = $ids;
            $result = CityLedgerTestHelper::book(
                User::query()->findOrFail($ownerId),
                Company::query()->findOrFail($companyId),
                $roomTypeId,
                $planId,
                $sourceId,
            );

            return $result->isRefused() ? 'refused:'.$result->refusal : 'booked';
        }, atTransaction: true);

        expect($outcomes)->toEqualCanonicalizing(['booked', 'refused:credit_override_reason_required']);
    });
})->group('concurrency');
