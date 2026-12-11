<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Data\Platform\PlatformAdminData;
use App\Models\User;
use Illuminate\Support\Collection;

final class AdminDirectory
{
    /**
     * @return Collection<int, PlatformAdminData>
     */
    public function list(): Collection
    {
        return User::query()
            ->where('is_admin', true)
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): PlatformAdminData => PlatformAdminData::fromUser($user));
    }
}
