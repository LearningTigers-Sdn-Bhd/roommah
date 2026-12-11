<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Exceptions\ActionRefused;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class InvitePlatformAdmin
{
    /**
     * Creates a platform admin with a random unguessable password hash and
     * emails a password reset link so the admin sets their own password (SEC-01).
     */
    public function __invoke(string $name, string $email): User
    {
        $normalizedEmail = Str::lower(trim($email));
        $normalizedName = trim($name);

        $user = DB::transaction(function () use ($normalizedName, $normalizedEmail): User {
            $existing = User::query()
                ->where('email', $normalizedEmail)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw ActionRefused::because(
                    __('An account with this email already exists. Use a different email for the platform admin account.'),
                    'email_already_exists',
                    422,
                );
            }

            $admin = new User;
            $admin->forceFill([
                'name' => $normalizedName,
                'email' => $normalizedEmail,
                'password' => Hash::make(Str::random(64)),
                'email_verified_at' => now(),
                'is_admin' => true,
                'email_device_check' => false,
            ])->save();

            return $admin;
        });

        Password::broker(config('fortify.passwords'))->sendResetLink([
            'email' => $user->email,
        ]);

        return $user;
    }
}
