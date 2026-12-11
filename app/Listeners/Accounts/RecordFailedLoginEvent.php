<?php

declare(strict_types=1);

namespace App\Listeners\Accounts;

use App\Actions\Accounts\RecordSignIn;
use App\Enums\Accounts\SignInResult;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

final class RecordFailedLoginEvent
{
    public function __construct(
        private readonly RecordSignIn $recordSignIn,
        private readonly Request $request,
    ) {}

    public function handle(Failed $event): void
    {
        if ($event->guard !== config('fortify.guard')) {
            return;
        }

        $user = $event->user instanceof User
            ? $event->user
            : $this->accountFor($event->credentials[Fortify::username()] ?? null);

        ($this->recordSignIn)(SignInResult::Failed, $user, $this->request);
    }

    private function accountFor(mixed $email): ?User
    {
        if (! is_string($email) || $email === '') {
            return null;
        }

        return User::query()->where(Fortify::username(), Str::lower($email))->first();
    }
}
