<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('only active platform admins with two-factor pass the horizon gate', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $adminWithoutTwoFactor = User::factory()->admin()->create();
    $deactivatedAdmin = User::factory()->admin()->withTwoFactor()->deactivated()->create();
    $staff = User::factory()->create();

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($adminWithoutTwoFactor)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($deactivatedAdmin)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::allows('viewHorizon'))->toBeFalse();
});
