<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\Partner;
use App\Models\Property\Property;
use App\Models\User;

final class PartnerAccess
{
    public function activeFor(User $user): ?Partner
    {
        if ($user->isDeactivated()) {
            return null;
        }

        return Partner::query()->where('user_id', $user->id)->where('status', PartnerStatus::Active)->first();
    }

    public function mayAccess(User $user, Property $property): bool
    {
        return $property->partner_id !== null && ! $user->isDeactivated()
            && Partner::query()->whereKey($property->partner_id)->where('user_id', $user->id)->where('status', PartnerStatus::Active)->exists();
    }
}
