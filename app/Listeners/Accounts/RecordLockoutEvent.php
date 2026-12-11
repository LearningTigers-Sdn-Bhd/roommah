<?php

declare(strict_types=1);

namespace App\Listeners\Accounts;

use App\Actions\Accounts\RecordSignIn;
use App\Enums\Accounts\SignInResult;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

final class RecordLockoutEvent
{
    public function __construct(
        private readonly RecordSignIn $recordSignIn,
    ) {}

    public function handle(Lockout $event): void
    {
        $email = $event->request->input(Fortify::username());
        $user = is_string($email) && $email !== ''
            ? User::query()->where(Fortify::username(), Str::lower($email))->first()
            : null;

        ($this->recordSignIn)(SignInResult::LockedOut, $user, $event->request);
    }
}
