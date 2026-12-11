<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Exceptions\ActionRefused;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

final class DeleteOwnAccount
{
    /**
     * Platform admins leave through the admin list, which protects the last one.
     */
    public function __invoke(User $user): void
    {
        if ($user->is_admin) {
            throw ActionRefused::because(
                __('Platform admins cannot delete their own account. Ask another platform admin to remove you.'),
                'admin_cannot_delete_self',
            );
        }

        if ($user->memberships()->exists()) {
            throw ActionRefused::because(
                __('Staff accounts with a property membership cannot be deleted from the profile page. Ask a property manager or owner to deactivate your access.'),
                'staff_cannot_delete_self',
            );
        }

        Auth::logout();
        $user->delete();
    }
}
