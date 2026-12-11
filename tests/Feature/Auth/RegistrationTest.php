<?php

declare(strict_types=1);

use App\Models\User;

test('public sign-up is closed', function () {
    $this->get('/register')->assertNotFound();

    $this->post('/register', [
        'name' => 'Stranger',
        'email' => 'owner@hotel.test',
        'password' => 'StrongPass#12345',
        'password_confirmation' => 'StrongPass#12345',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::query()->where('email', 'owner@hotel.test')->exists())->toBeFalse();
});
