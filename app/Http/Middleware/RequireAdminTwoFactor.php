<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Platform\AdminTwoFactor;
use App\Support\Toast;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks platform admin write actions until two-factor authentication is confirmed
 * (required by default outside local; SEC-09).
 */
final class RequireAdminTwoFactor
{
    public function __construct(
        private readonly AdminTwoFactor $adminTwoFactor,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $this->adminTwoFactor->isMissingFor($user instanceof User ? $user : null)) {
            return $next($request);
        }

        $message = __('Two-factor authentication is required for this action. Enable it in Security settings first.');

        abort_if($request->expectsJson(), 403, $message);

        Toast::error($message);

        return back(fallback: route('admin.dashboard'));
    }
}
