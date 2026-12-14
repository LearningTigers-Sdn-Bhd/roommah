<?php

declare(strict_types=1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
});

it('shows the admin Bookings tab to platform admins with two-factor only', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.commissions.index'))->assertNotFound();

    // An admin without confirmed two-factor is sent to the two-factor step, not to the data.
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.commissions.index'))->assertRedirect();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(route('admin.commissions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/commissions/index')
            ->has('bookings.data', 0)
            ->has('cards', 0));
});

it('answers 422 for malformed filters instead of querying', function (string $field, mixed $bad): void {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->getJson(route('admin.commissions.index', ['filter' => [$field => $bad]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('filter.'.$field);
})->with([
    'date text' => ['date', 'abc'],
    'period list' => ['period', ['month']],
    'service unknown' => ['service', 'hotel'],
]);
