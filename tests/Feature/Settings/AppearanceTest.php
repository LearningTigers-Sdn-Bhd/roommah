<?php

declare(strict_types=1);

use App\Models\User;

test('every signed-in user, admins included, can open the appearance settings', function (): void {
    foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
        $this->actingAs($user)->get(route('appearance.edit'))->assertOk();
    }

    auth()->logout();
    $this->get(route('appearance.edit'))->assertRedirect(route('login'));
});

test('the saved theme colour is set on the page from the first paint', function (): void {
    $this->actingAs(User::factory()->create())
        ->withUnencryptedCookie('palette', 'deep-sea')
        ->get(route('appearance.edit'))
        ->assertSee('data-palette="deep-sea"', false);
});

test('without a theme cookie the page has no palette', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('appearance.edit'))
        ->assertDontSee('data-palette', false);
});

test('a theme cookie that is not a plain palette id is ignored', function (string $value): void {
    $this->actingAs(User::factory()->create())
        ->withUnencryptedCookie('palette', $value)
        ->get(route('appearance.edit'))
        ->assertDontSee('data-palette', false);
})->with(['default', '"><script>alert(1)</script>', 'UPPER', 'a', str_repeat('a', 80)]);
