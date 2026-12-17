<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Models\Accounts\UserTrustedDevice;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;

final class TrustedDevices
{
    public const string COOKIE = 'roommah_device';

    public const int TRUST_DAYS = 90;

    public function __construct(
        private readonly Application $app,
    ) {}

    public function isEnabled(): bool
    {
        if ($this->app->isLocal()) {
            return (bool) config('auth.new_device_check', true);
        }

        // Outside local (including production and tests), the check is always on.
        return true;
    }

    public function requiresCheck(User $user): bool
    {
        // Admins are never asked for the emailed code (D-052).
        if (! $this->isEnabled() || $user->isPlatformAdmin()) {
            return false;
        }

        return $user->email_device_check && ! $user->hasEnabledTwoFactorAuthentication();
    }

    public function find(User $user, Request $request): ?UserTrustedDevice
    {
        $token = $this->token($request);

        if ($token === null) {
            return null;
        }

        return UserTrustedDevice::query()
            ->whereBelongsTo($user)
            ->where('token_hash', hash('sha256', $token))
            ->active()
            ->first();
    }

    public function token(Request $request): ?string
    {
        $token = $request->cookie(self::COOKIE);

        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 ? $token : null;
    }
}
