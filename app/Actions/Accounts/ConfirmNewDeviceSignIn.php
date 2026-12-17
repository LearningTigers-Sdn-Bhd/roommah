<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Accounts\EmailOtp;
use App\Models\User;
use App\Services\Accounts\NewDeviceCodes;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class ConfirmNewDeviceSignIn
{
    public function __construct(
        private readonly TrustDevice $trustDevice,
    ) {}

    /**
     * Counts each try in a single conditional update before verifying the hash,
     * and deletes atomically so a code cannot be reused even under concurrency.
     */
    public function __invoke(User $user, string $code, bool $remember, Request $request): bool
    {
        if ($user->isDeactivated()) {
            return false;
        }

        $initial = $user->initial_password_expires_at !== null;
        if ($initial) {
            if ($user->initial_password_expires_at->isPast()) {
                return false;
            }
            $request->validate(['password' => ['required', 'string', 'confirmed', Password::default()]]);
            if (Hash::check((string) $request->input('password'), $user->password)) {
                throw ValidationException::withMessages(['password' => __('Choose a password different from the initial password.')]);
            }
        }

        $pending = EmailOtp::query()->whereBelongsTo($user)->first();

        if ($pending === null) {
            return false;
        }

        $claimed = EmailOtp::query()
            ->whereKey($pending->id)
            ->where('attempts', '<', NewDeviceCodes::MAX_ATTEMPTS)
            ->where('expires_at', '>', now())
            ->increment('attempts');

        if ($claimed === 0 || ! Hash::check($code, $pending->code_hash)) {
            return false;
        }

        $deleted = EmailOtp::query()->whereKey($pending->id)->delete();

        if ($deleted === 0) {
            return false;
        }

        if ($initial) {
            $changed = User::query()->whereKey($user->id)->where('password', $user->password)
                ->whereNull('deactivated_at')->where('initial_password_expires_at', '>', now())
                ->update(['password' => Hash::make((string) $request->input('password')), 'email_verified_at' => now(), 'initial_password_expires_at' => null]);
            if ($changed !== 1) {
                return false;
            }
            $user->refresh();
            event(new Verified($user));
        }

        Auth::login($user, $remember);
        ($this->trustDevice)($user, $request);

        return true;
    }
}
