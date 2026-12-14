<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Companies\CompanyUserStatus;
use App\Enums\Property\PropertyStatus;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a company login into `/portal/{property:code}` only with an Active link at a Live property. Anything else
 * answers 404, so another company's property cannot be probed. The company identity is the link, never the request.
 */
final class EnsurePortalAccess
{
    public const string LINK = 'portalCompanyUser';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException(redirectTo: route('login'));
        }

        $property = $request->route('property');

        if (! $property instanceof Property || ! $user->is_company_user) {
            abort(404);
        }

        $link = CompanyUser::query()
            ->with('company')
            ->where('property_id', $property->id)
            ->where('user_id', $user->id)
            ->where('status', CompanyUserStatus::Active->value)
            ->first();

        if ($link === null || $property->status !== PropertyStatus::Live) {
            abort(404);
        }

        $request->attributes->set(self::LINK, $link);

        return $next($request);
    }

    /**
     * The company link of the current portal request.
     */
    public static function link(Request $request): ?CompanyUser
    {
        $link = $request->attributes->get(self::LINK);

        return $link instanceof CompanyUser ? $link : null;
    }
}
