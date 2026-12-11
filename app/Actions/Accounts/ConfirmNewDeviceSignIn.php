<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Accounts\EmailOtp;
use App\Models\User;
use App\Services\Accounts\NewDeviceCodes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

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

        Auth::login($user, $remember);
        $request->session()->regenerate();
        ($this->trustDevice)($user, $request);

        return true;
    }
}
