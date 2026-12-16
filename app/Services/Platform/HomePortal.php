<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\User;

/**
 * Which portal a signed-in person belongs to. Pages every role shares (account settings, inbox) use it to show that
 * portal's menu. The order matches the /dashboard redirect.
 */
final class HomePortal
{
    public function __construct(private readonly PartnerAccess $partners) {}

    /**
     * @return array{kind: 'admin'|'company'|'owner'|'partner'|'staff', partnerName: string|null}
     */
    public function for(User $user): array
    {
        if ($user->isPlatformAdmin()) {
            return ['kind' => 'admin', 'partnerName' => null];
        }

        if ($user->is_company_user) {
            return ['kind' => 'company', 'partnerName' => null];
        }

        if ($user->is_unit_owner) {
            return ['kind' => 'owner', 'partnerName' => null];
        }

        $partner = $this->partners->activeFor($user);

        return $partner === null
            ? ['kind' => 'staff', 'partnerName' => null]
            : ['kind' => 'partner', 'partnerName' => $partner->name];
    }
}
