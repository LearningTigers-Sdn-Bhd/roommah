<?php

declare(strict_types=1);

namespace App\Listeners\Portal;

use App\Actions\Portal\SetCompanyPortalLogin;
use App\Enums\Portal\PortalLoginOutcome;
use App\Events\Companies\CompanyCreated;
use App\Services\Portal\PortalLoginCheck;
use Illuminate\Validation\ValidationException;

/**
 * Invites the portal login given on the company form. A refused email stops the whole save.
 */
final class InviteCompanyPortalLogin
{
    public function __construct(
        private SetCompanyPortalLogin $setPortalLogin,
        private PortalLoginCheck $loginCheck,
    ) {}

    public function handle(CompanyCreated $event): void
    {
        if ($event->portalEmail === null) {
            return;
        }

        if (($this->setPortalLogin)($event->actor, $event->company, $event->portalEmail) === PortalLoginOutcome::Refused) {
            throw ValidationException::withMessages([
                $event->portalEmailKey => $this->loginCheck->refusal($event->company, $event->portalEmail)?->message()
                    ?? __('This email cannot be the portal login.'),
            ]);
        }
    }
}
