<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Data\Platform\PartnerSignInData;
use App\Enums\Platform\PartnerStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ResetPartnerTemporaryPassword
{
    public function __invoke(User $admin, Partner $partner): PartnerSignInData
    {
        return DB::transaction(function () use ($admin, $partner): PartnerSignInData {
            $locked = Partner::query()->lockForUpdate()->findOrFail($partner->id);
            $user = $locked->user_id === null ? null : User::query()->lockForUpdate()->find($locked->user_id);

            if ($locked->status !== PartnerStatus::Active || $user === null) {
                throw ActionRefused::because(__('Only an active partner can get a new temporary password.'), 'partner_password_reset_refused');
            }

            // Those sign-ins skip the forced change, so a reset could not be enforced.
            if ($user->hasEnabledTwoFactorAuthentication() || $user->passkeys()->exists()) {
                throw ActionRefused::because(__('This partner uses two-factor sign-in or a passkey. Ask them to use Forgot password.'), 'partner_password_reset_refused');
            }

            $password = Str::password(12, symbols: false);
            $user->forceFill([
                'password' => $password,
                'initial_password_expires_at' => now()->addHours(PartnerSignInData::VALID_HOURS),
                'remember_token' => null,
            ])->save();

            activity()->causedBy($admin)->event('partner.temporary-password-reset')
                ->withProperties(['partner_id' => $locked->id])->log('Partner temporary password reset');

            return new PartnerSignInData($locked->id, $user->email, $password);
        });
    }
}
