<?php

declare(strict_types=1);

use App\Enums\Accounts\SignInResult;
use App\Models\Accounts\SignInEvent;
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
    foreach (['AMINAH@example.test', 'minah'] as $search) {
        $this->actingAs($admin)->get(route('admin.sign-in-log.index', ['search' => $search]))
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 1)->where('events.data.0.id', $wanted->id));
    }
});

test('the log refuses a bad result or date', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.sign-in-log.index', ['result' => 'nope', 'from' => 'yesterday']))
        ->assertSessionHasErrors(['result', 'from']);
});
