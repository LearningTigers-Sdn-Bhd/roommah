<?php

declare(strict_types=1);

use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

test('it creates three live hotels with stays in every state and one admin from the config', function () {
    config(['platform.demo_admin' => ['email' => 'Demo@Example.com', 'password' => 'demo-password-1']]);
    $now = now()->toIso8601String();

    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('email', 'demo@example.com')->sole();
    $hotels = Property::query()->where('name', 'like', 'Demo %')->orderBy('id')->get();

    expect($admin->email)->toBe('demo@example.com')
        ->and($admin->isPlatformAdmin())->toBeTrue()
        ->and(Hash::check('demo-password-1', $admin->password))->toBeTrue()
        ->and($hotels)->toHaveCount(3)
        ->and(now()->toIso8601String())->toBe($now)
        ->and(config('mail.default'))->toBe('array');

    foreach ($hotels as $hotel) {
        $today = now()->setTimezone('Asia/Kuala_Lumpur')->toDateString();
        $units = ReservationUnit::query()->where('property_id', $hotel->id)->get();

        expect(app(PropertyOwners::class)->isOwner($hotel, $admin))->toBeTrue()
            ->and($hotel->businessDates()->orderByDesc('date')->firstOrFail()->date->toDateString())->toBe($today)
            ->and($units->pluck('status')->unique()->count())->toBe(count(UnitStatus::cases()))
            ->and($units->where('status', UnitStatus::Confirmed)->contains(fn ($unit): bool => $unit->arrival_date->toDateString() === $today))->toBeTrue()
            ->and($units->where('status', UnitStatus::CheckedIn)->contains(fn ($unit): bool => $unit->departure_date->toDateString() === $today))->toBeTrue();

        $this->actingAs($admin)->get(route('property.dashboard', $hotel))->assertOk();
    }

    $lines = FolioLine::query()->count();
    config(['platform.demo_admin.password' => 'demo-password-2']);
    $this->seed(DemoSeeder::class);

    expect(Property::query()->where('name', 'like', 'Demo %')->count())->toBe(3)
        ->and(FolioLine::query()->count())->toBe($lines)
        ->and(Hash::check('demo-password-2', $admin->refresh()->password))->toBeTrue();
});

test('it refuses to run without an admin login', function () {
    config(['platform.demo_admin' => ['email' => null, 'password' => null]]);
    $users = User::query()->count();

    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(ValidationException::class, 'DEMO_ADMIN_EMAIL')
        ->and(User::query()->count())->toBe($users);
});

test('it refuses to run in production', function () {
    $this->app['env'] = 'production';
    $users = User::query()->count();

    expect(fn () => app()->call([new DemoSeeder, 'run']))->toThrow(LogicException::class)
        ->and(User::query()->count())->toBe($users);
});
