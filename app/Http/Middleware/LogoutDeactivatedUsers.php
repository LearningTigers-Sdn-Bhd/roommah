<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of a deactivated user, or of one whose password was reset to an
 * initial one, on any web request including sessions restored from a remember-me cookie.
 */
final class LogoutDeactivatedUsers
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Signing in clears the initial password, so a session that sees one predates a reset.
        if (! $user instanceof User || (! $user->isDeactivated() && $user->initial_password_expires_at === null)) {
            return $next($request);
        }

        $status = $user->isDeactivated()
            ? __('Your account is deactivated. Ask an administrator to reactivate it.')
            : __('Your password was reset. Sign in with the new temporary password.');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('status', $status);
    }
}
