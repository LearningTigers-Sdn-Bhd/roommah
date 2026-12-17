<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Staff\PropertyOwners;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use LogicException;

final class DemoCityStaffSeeder extends Seeder
{
    public function run(PropertyOwners $owners): void
    {
        if (app()->isProduction()) {
            throw new LogicException('Demo data is not allowed in production.');
        }
        $password = config('platform.demo_staff_password');
        Validator::make(['password' => $password], ['password' => ['required', 'string', Password::default()]], ['password.required' => 'Set DEMO_STAFF_PASSWORD first.'])->validate();
        $hotel = Property::query()->where('name', 'Demo City Hotel')->sole();
        $admin = User::query()->where('email', strtolower((string) config('platform.demo_admin.email')))->sole();
        if (! $admin->isPlatformAdmin() || ! $owners->isOwner($hotel, $admin)) {
            throw new LogicException('Expected the demo admin to own Demo City Hotel.');
        }
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($hotel->id);
        try {
            DB::transaction(function () use ($hotel, $password): void {
                foreach (DefaultRoleEnum::cases() as $default) {
                    $email = str_replace('_', '-', $default->value).'@demo.roommah.test';
                    $role = Role::query()->where('property_id', $hotel->id)->where('default_role', $default)->sole();
                    $user = User::query()->firstOrNew(['email' => $email]);
                    if ($user->exists) {
                        if ($user->isPlatformAdmin() || ! $user->memberships()->where('property_id', $hotel->id)->exists() || ! $user->hasRole($role)) {
                            throw new LogicException("Existing account does not match demo role: {$email}");
                        }

                        continue;
                    }
                    $user->forceFill(['name' => 'Demo '.$default->label(), 'password' => $password, 'email_verified_at' => now()])->save();
                    $user->memberships()->create(['property_id' => $hotel->id]);
                    $user->assignRole($role);
                }
            });
        } finally {
            setPermissionsTeamId($previous);
        }
    }
}
