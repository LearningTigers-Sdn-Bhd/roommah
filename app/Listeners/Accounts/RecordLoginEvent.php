<?php

declare(strict_types=1);

namespace App\Listeners\Accounts;

use App\Actions\Accounts\RecordSignIn;
use App\Enums\Accounts\SignInResult;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

final class RecordLoginEvent
{
    public function __construct(
        private readonly RecordSignIn $recordSignIn,
        private readonly Request $request,
    ) {}

    public function handle(Login $event): void
    {
        if ($event->guard !== config('fortify.guard') || ! $event->user instanceof User) {
            return;
        }

        ($this->recordSignIn)(SignInResult::Succeeded, $event->user, $this->request);
    }
}
