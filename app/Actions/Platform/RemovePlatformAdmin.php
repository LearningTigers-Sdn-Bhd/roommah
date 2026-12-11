<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Exceptions\ActionRefused;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RemovePlatformAdmin
{
    public function __invoke(User $actor, User $target): void
    {
        if ($actor->id === $target->id) {
            throw ActionRefused::because(
                __('You cannot remove your own platform admin access. Ask another platform admin to do it.'),
                'cannot_remove_self',
                422,
            );
        }

        DB::transaction(function () use ($target): void {
            $activeAdmins = User::query()
                ->where('is_admin', true)
                ->whereNull('deactivated_at')
                ->lockForUpdate()
                ->get();

            $lockedTarget = $activeAdmins->firstWhere('id', $target->id);

            if ($lockedTarget === null) {
                throw ActionRefused::because(
                    __('This user is not an active platform admin.'),
                    'not_platform_admin',
                    422,
                );
            }

            if ($activeAdmins->count() <= 1) {
                throw ActionRefused::because(
                    __('Cannot remove the last platform admin. Invite another platform admin first.'),
                    'last_platform_admin',
                    422,
                );
            }

            $lockedTarget->forceFill([
                'is_admin' => false,
                'deactivated_at' => now(),
            ])->save();
        });
    }
}
