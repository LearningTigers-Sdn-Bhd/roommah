<?php

declare(strict_types=1);

use App\Enums\Accounts\SignInResult;
use App\Models\Accounts\SignInEvent;
use App\Models\Platform\Partner;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('only platform admins can open the sign-in log', function (): void {
    $this->get(route('admin.sign-in-log.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.sign-in-log.index'))->assertNotFound();
});

test('the log lists sign-ins newest first with counts for every result', function (): void {
    $admin = User::factory()->admin()->create();
    SignInEvent::factory()->create(['result' => SignInResult::Failed, 'occurred_at' => now()->subHour()]);
    $latest = SignInEvent::factory()->create(['result' => SignInResult::LockedOut, 'occurred_at' => now()]);

    $this->actingAs($admin)->get(route('admin.sign-in-log.index'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/sign-in-log/index')
        ->where('events.data.0.id', $latest->id)
        ->where('counts', ['succeeded' => 0, 'failed' => 1, 'two_factor_failed' => 0, 'locked_out' => 1])
        ->has('events.data', 2));
});

test('the log filters by result, exact IP address, exact email and name', function (): void {
    $admin = User::factory()->admin()->create();
    $mine = User::factory()->create(['name' => 'Aminah Tester', 'email' => 'aminah@example.test']);
    $wanted = SignInEvent::factory()->create(['user_id' => $mine->id, 'result' => SignInResult::Failed, 'ip_address' => '203.0.113.9', 'ip_address_hash' => SignInEvent::hashIp('203.0.113.9')]);
    SignInEvent::factory()->create(['result' => SignInResult::Succeeded]);

    foreach (['result' => 'failed', 'search' => '203.0.113.9'] as $key => $value) {
        $this->actingAs($admin)->get(route('admin.sign-in-log.index', [$key => $value]))
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 1)->where('events.data.0.id', $wanted->id));
    }
    $this->actingAs($admin)->get(route('admin.sign-in-log.index', ['search' => 'minah', 'result' => 'succeeded']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.total', 0)
            ->where('counts.succeeded', 0)
            ->where('counts.failed', 1));

    foreach (['AMINAH@example.test', 'minah'] as $search) {
        $this->actingAs($admin)->get(route('admin.sign-in-log.index', ['search' => $search]))
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 1)->where('events.data.0.id', $wanted->id));
    }
});

test('sign-in day filters include Malaysia midnight and stop before the next midnight', function (): void {
    $admin = User::factory()->admin()->create();
    SignInEvent::factory()->create(['occurred_at' => '2026-07-01 15:59:59']);
    $start = SignInEvent::factory()->create(['occurred_at' => '2026-07-01 16:00:00']);
    $end = SignInEvent::factory()->create(['occurred_at' => '2026-07-02 15:59:59']);
    SignInEvent::factory()->create(['occurred_at' => '2026-07-02 16:00:00']);

    $this->actingAs($admin)->get(route('admin.sign-in-log.index', ['from' => '2026-07-02', 'to' => '2026-07-02', 'per_page' => 50]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.per_page', 50)
            ->where('events.total', 2)
            ->where('events.data.0.id', $end->id)
            ->where('events.data.1.id', $start->id));
});

test('the log refuses a bad result or date', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.sign-in-log.index', ['result' => 'nope', 'from' => 'yesterday']))
        ->assertSessionHasErrors(['result', 'from']);
});

test('a row shows session status, network and where the account works', function (): void {
    config(['session.lifetime' => 120]);
    $partner = Partner::factory()->active()->create(['name' => 'Acme Partners']);
    $event = SignInEvent::factory()->create([
        'user_id' => $partner->user_id,
        'asn' => 9534,
        'last_active_at' => now()->subMinutes(30),
    ]);
    $out = SignInEvent::factory()->create(['signed_out_at' => now()]);
    $failed = SignInEvent::factory()->create(['result' => SignInResult::Failed, 'last_active_at' => null]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.sign-in-log.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.data', fn ($rows): bool => collect($rows)->keyBy('id')->map(fn ($row): array => [
                $row['session'], $row['sessionTone'], $row['network'], $row['userWhere'],
            ])->only([$event->id, $out->id, $failed->id])->all() == [
                $event->id => ['Idle', 'warning', 'Maxis', 'Acme Partners'],
                $out->id => ['Signed out', 'neutral', 'TM / Unifi', null],
                $failed->id => [null, null, 'TM / Unifi', null],
            ]));
});

test('the log filters by property membership and sorts oldest first', function (): void {
    $admin = User::factory()->admin()->create();
    $membership = PropertyMembership::factory()->create();
    $mine = SignInEvent::factory()->create(['user_id' => $membership->user_id, 'occurred_at' => now()->subDay()]);
    SignInEvent::factory()->create();
    $newer = SignInEvent::factory()->create(['user_id' => $membership->user_id, 'occurred_at' => now()]);

    $this->actingAs($admin)->get(route('admin.sign-in-log.index', ['property' => $membership->property_id, 'sort' => 'occurred_at']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.total', 2)
            ->where('events.data.0.id', $mine->id)
            ->where('events.data.1.id', $newer->id)
            ->where('filters.sort', 'occurred_at'));
});
