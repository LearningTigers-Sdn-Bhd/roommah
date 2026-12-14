<?php

declare(strict_types=1);

use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CommissionRateSeed;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
    CommissionRateSeed::ensure();
});

it('requires platform admin and confirmed two-factor on every settings endpoint', function (): void {
    $property = Property::factory()->create();
    // A real period: an unknown id answers 404 while binding, before the admin check.
    $period = PropertyCommissionPeriod::query()->create([
        'property_id' => $property->id, 'service' => 'booking_engine', 'starts_on' => '2026-12-17',
    ]);
    $endpoints = [
        ['GET', route('admin.settings.commissions')],
        ['POST', route('admin.settings.commissions.rates.store')],
        ['GET', route('admin.properties.commissions', $property)],
        ['POST', route('admin.properties.commissions.start', $property)],
        ['PUT', route('admin.properties.commissions.stop', [$property, $period->id])],
        ['DELETE', route('admin.properties.commissions.cancel', [$property, $period->id])],
    ];

    // Non-admins get 404 on admin routes (Gate 'admin' denies as not found). Admins without confirmed 2FA get 403.
    $this->actingAs(User::factory()->withTwoFactor()->create());
    foreach ($endpoints as [$method, $url]) {
        $this->json($method, $url)->assertNotFound();
    }

    $this->actingAs(User::factory()->admin()->create());
    foreach ($endpoints as [$method, $url]) {
        $this->json($method, $url)->assertForbidden();
    }
});

it('adds rates without overwriting history and shows the applicable status in Malaysia time', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();
    $url = route('admin.settings.commissions.rates.store');
    $rate = ['service' => 'booking_engine', 'rate' => '12.50', 'effective_from' => '2026-12-15'];

    $this->actingAs($admin)->postJson($url, [...$rate, 'effective_from' => '2026-12-14'])->assertUnprocessable();
    $this->postJson($url, $rate)->assertRedirect(route('admin.settings.commissions'));
    $this->postJson($url, [...$rate, 'rate' => '99'])->assertUnprocessable();
    $this->postJson($url, [...$rate, 'rate' => '0', 'effective_from' => '2026-12-16'])->assertRedirect();

    $this->get(route('admin.settings.commissions'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings/commissions')
        ->where('commissionRates.0.status.label', 'Scheduled')
        ->where('commissionRates.1.rate', '12.50')
        ->where('commissionRates.1.status.label', 'Current')
        ->where('commissionRates.2.status.label', 'Past'));
    $this->get(route('admin.properties.commissions', $property))->assertInertia(fn (Assert $page) => $page
        ->where('commissionServices.0.rate', '12.50'));

    $audit = Activity::query()->where('event', 'commission.rate-created')->where('properties->effective_from', '2026-12-15')->sole();
    expect($audit->causer_id)->toBe($admin->id)->and($audit->properties->get('rate'))->toBe('12.50');
});

it('validates malformed rate, service and date input before querying', function (string $field, mixed $bad): void {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->postJson(route('admin.settings.commissions.rates.store'), array_replace([
            'service' => 'booking_engine', 'rate' => '12.50', 'effective_from' => '2026-12-15',
        ], [$field => $bad]))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'rate text' => ['rate', 'abc'],
    'rate oversized' => ['rate', str_repeat('9', 80)],
    'rate above maximum' => ['rate', '100.01'],
    'rate exponent' => ['rate', '1e1'],
    'rate list' => ['rate', ['12.50']],
    'service list' => ['service', ['booking_engine']],
    'effective date list' => ['effective_from', ['2026-12-15']],
]);

it('starts, stops and cancels periods without overlaps or audit gaps', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();
    $other = Property::factory()->create();
    $index = route('admin.properties.commissions', $property);
    $start = route('admin.properties.commissions.start', $property);
    $payload = ['service' => 'channel_manager', 'starts_on' => '2026-12-15'];
    $this->actingAs($admin)->postJson($start, [...$payload, 'starts_on' => '2026-12-14'])->assertUnprocessable();
    $this->postJson($start, $payload)->assertRedirect($index);
    $period = PropertyCommissionPeriod::query()->where('property_id', $property->id)->sole();
    $stop = route('admin.properties.commissions.stop', [$property, $period->id]);
    $cancel = route('admin.properties.commissions.cancel', [$property, $period->id]);
    $this->postJson($start, $payload)->assertUnprocessable();
    $this->deleteJson($cancel)->assertUnprocessable();
    $this->putJson($stop, ['ends_on' => ['2026-12-16']])->assertJsonValidationErrors('ends_on');
    $this->putJson($stop, ['ends_on' => '2026-12-16'])->assertRedirect($index);
    $this->putJson($stop, ['ends_on' => '2026-12-16'])->assertUnprocessable();
    $this->postJson($start, [...$payload, 'starts_on' => '2026-12-16'])->assertUnprocessable();
    $this->postJson($start, [...$payload, 'starts_on' => ['2026-12-17']])->assertJsonValidationErrors('starts_on');
    $this->postJson($start, [...$payload, 'starts_on' => '2026-12-17'])->assertRedirect($index);
    $future = PropertyCommissionPeriod::query()->where('property_id', $property->id)->whereNull('ends_on')->sole();
    $this->putJson(route('admin.properties.commissions.stop', [$property, $future->id]), ['ends_on' => '2026-12-16'])->assertUnprocessable();
    $this->postJson(route('admin.properties.commissions.start', $other), $payload)->assertRedirect();

    $this->get($index)->assertInertia(fn (Assert $page) => $page
        ->component('admin/properties/commissions')->where('property.code', $property->code)
        ->has('commissionHistory', 2)->where('commissionHistory.0.id', $future->id)
        ->where('commissionHistory.0.hasStarted', false)->where('commissionHistory.0.createdBy', $admin->name)
        ->where('commissionServices.1.period.id', $period->id)->where('commissionServices.1.period.endsOn', '2026-12-16'));

    $futureCancel = route('admin.properties.commissions.cancel', [$property, $future->id]);
    $this->deleteJson($futureCancel)->assertRedirect($index);
    $this->deleteJson($futureCancel)->assertNotFound();
    expect(Activity::query()->where('property_id', $property->id)->where('event', 'like', 'commission.period-%')->orderBy('id')->pluck('event')->all())
        ->toBe(['commission.period-started', 'commission.period-stopped', 'commission.period-started', 'commission.period-cancelled']);
});

it('does not resolve malformed, out-of-range or foreign-property period ids', function (): void {
    [$property, $other] = Property::factory()->count(2)->create()->all();
    $foreign = PropertyCommissionPeriod::query()->create([
        'property_id' => $other->id, 'service' => 'booking_engine', 'starts_on' => '2026-12-17',
    ]);
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());

    foreach ([$foreign->id, 'abc', '1e2', '9223372036854775808', '100000000000000000000000'] as $id) {
        $this->putJson(route('admin.properties.commissions.stop', [$property, $id]), ['ends_on' => '2026-12-17'])->assertNotFound();
        $this->deleteJson(route('admin.properties.commissions.cancel', [$property, $id]))->assertNotFound();
    }
    expect($foreign->refresh()->ends_on)->toBeNull();
});

it('keeps a future period that already contributed a commission entry', function (): void {
    $unit = ReservationUnit::factory()->cancelled()->create(['departure_date' => '2026-12-20']);
    $property = Property::query()->findOrFail($unit->property_id);
    $period = PropertyCommissionPeriod::query()->create([
        'property_id' => $property->id, 'service' => 'channel_manager', 'starts_on' => '2026-12-17',
    ]);
    DB::table('commission_entries')->insert([
        'property_id' => $property->id, 'reservation_id' => $unit->reservation_id, 'type' => 'commission',
        'service' => 'channel_manager', 'base_amount' => '100.00', 'rate' => '3.00', 'amount' => '-3.00',
        'business_date' => '2026-12-14', 'due_date' => '2026-12-14', 'idempotency_key' => 'future-period-used', 'created_at' => now(),
    ]);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->deleteJson(route('admin.properties.commissions.cancel', [$property, $period->id]))->assertUnprocessable();
    $this->assertDatabaseHas('property_commission_periods', ['id' => $period->id]);
    $this->assertDatabaseHas('commission_entries', ['idempotency_key' => 'future-period-used', 'amount' => '-3.00']);
});
