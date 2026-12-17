<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\User;
use Illuminate\Http\Request;

/** Remembers the property or group a staff user last opened, so sign-in lands there. */
final class RememberWorkspace
{
    /** @param array{last_property_id?: int, last_property_group_id: int|null} $last */
    public function __invoke(Request $request, User $user, array $last): void
    {
        // Only real page visits count: a prefetch or a background JSON call is not "opening" a workspace.
        if (! $request->isMethod('GET') || $request->header('Purpose') === 'prefetch'
            || (! $request->hasHeader('X-Inertia') && ! str_contains((string) $request->header('Accept'), 'text/html'))) {
            return;
        }

        $user->forceFill($last);

        if ($user->isDirty(array_keys($last))) {
            User::query()->whereKey($user->id)->toBase()->update($last);
            $user->syncOriginalAttributes(array_keys($last));
        }
    }
}
