<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('shared auth.user prop contains only the allowlisted fields', function () {
    $user = User::factory()->withTwoFactor()->create([
        'name' => 'Aina Rahman',
        'email' => 'aina@example.com',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($user): void {
            $authUser = $page->toArray()['props']['auth']['user'];

            expect($authUser)->toBeArray()
                ->and(array_keys($authUser))->toEqualCanonicalizing([
                    'id',
                    'name',
                    'email',
                    'avatar',
                    'email_verified_at',
                ])
                ->and($authUser['id'])->toBe($user->id)
                ->and($authUser['name'])->toBe('Aina Rahman')
                ->and($authUser['email'])->toBe('aina@example.com')
                ->and($authUser['avatar'])->toBeNull();
        });
});

test('guests receive null for auth.user', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user', null),
        );
});
