<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('only allowlisted emails pass the horizon gate', function () {
    config(['horizon.admins' => ['admin@example.com']]);

    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $staff = User::factory()->create(['email' => 'staff@example.com']);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::allows('viewHorizon'))->toBeFalse();
});

test('an allowlisted email must be verified to pass the horizon gate', function () {
    config(['horizon.admins' => ['admin@example.com']]);

    $admin = User::factory()->unverified()->create(['email' => 'admin@example.com']);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeFalse();
});
