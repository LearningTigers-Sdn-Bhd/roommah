<?php

declare(strict_types=1);

use App\Models\Platform\Partner;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('shared account pages tell the browser which portal the person belongs to', function (User $user, string $kind): void {
    foreach (['profile.edit', 'account.inbox.index'] as $route) {
        $this->actingAs($user)->get(route($route))->assertInertia(fn (Assert $page) => $page->where('homePortal.kind', $kind));
    }
})->with([
    'platform admin' => [fn () => User::factory()->admin()->create(), 'admin'],
    'company user' => [fn () => User::factory()->create(['is_company_user' => true]), 'company'],
    'unit owner' => [fn () => User::factory()->create(['is_unit_owner' => true]), 'owner'],
    'plain staff' => [fn () => User::factory()->create(), 'staff'],
]);

test('a partner gets their own portal and name on shared account pages', function (): void {
    $partner = Partner::factory()->active()->create();

    $this->actingAs($partner->user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('homePortal.kind', 'partner')->where('homePortal.partnerName', $partner->name));
});

test('an admin who is also a partner or owner is still shown as admin', function (): void {
    $partner = Partner::factory()->active()->create();
    $partner->user->forceFill(['is_admin' => true])->save();

    $this->actingAs($partner->user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('homePortal.kind', 'admin'));
});

test('signed-out visitors get no portal', function (): void {
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('homePortal', null));
});
