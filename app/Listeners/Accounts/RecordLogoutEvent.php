<?php

declare(strict_types=1);

namespace App\Listeners\Accounts;

use App\Actions\Accounts\RecordSignOut;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

final class RecordLogoutEvent
{
    public function __construct(
        private readonly RecordSignOut $recordSignOut,
        private readonly Request $request,
    ) {}

    public function handle(Logout $event): void
    {
        if ($event->guard !== config('fortify.guard') || ! $this->request->hasSession()) {
            return;
        }

        ($this->recordSignOut)($this->request->session());
    }
}
