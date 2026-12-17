<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\Accounts\EmailOtp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Fortify;

final class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        if ($user->isDeactivated()) {
            throw ValidationException::withMessages([
                Fortify::email() => __('Your account is deactivated. Ask an administrator to reactivate it.'),
            ]);
        }

        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        if ($user->initial_password_expires_at !== null) {
            if (Hash::check($input['password'], $user->password)) {
                throw ValidationException::withMessages(['password' => __('Choose a password different from the initial password.')]);
            }
            EmailOtp::query()->whereBelongsTo($user)->delete();
            $user->initial_password_expires_at = null;
        }
        $user->forceFill([
            'password' => $input['password'],
        ])->save();
    }
}
