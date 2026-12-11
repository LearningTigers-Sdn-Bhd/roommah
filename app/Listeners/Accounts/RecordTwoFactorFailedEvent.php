<?php

declare(strict_types=1);

namespace App\Listeners\Accounts;

use App\Actions\Accounts\RecordSignIn;
use App\Enums\Accounts\SignInResult;
use Illuminate\Http\Request;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

final class RecordTwoFactorFailedEvent
{
    public function __construct(
        private readonly RecordSignIn $recordSignIn,
        private readonly Request $request,
    ) {}

    public function handle(TwoFactorAuthenticationFailed $event): void
    {
        ($this->recordSignIn)(SignInResult::TwoFactorFailed, $event->user, $this->request);
    }
}
