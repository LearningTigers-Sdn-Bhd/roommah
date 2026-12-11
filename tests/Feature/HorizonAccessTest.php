<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('only active platform admins pass the horizon gate', function () {
    $admin = User::factory()->admin()->create();
    $deactivatedAdmin = User::factory()->admin()->deactivated()->create();
    $staff = User::factory()->create();

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($deactivatedAdmin)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::allows('viewHorizon'))->toBeFalse();
});
