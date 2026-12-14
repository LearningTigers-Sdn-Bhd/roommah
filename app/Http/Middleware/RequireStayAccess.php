<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\SelfCheckIn\StayAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireStayAccess
{
    private const string STAY = 'self-check-in.stay';

    private const string GRANT_ID = 'self-check-in.grant-id';

    public function __construct(private readonly StayAccess $access) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');
        abort_unless($property instanceof Property, 404);

        $key = self::sessionKey($property);
        $grantId = $request->session()->get($key);
        abort_unless(is_int($grantId), 404);

        $stay = $this->access->resolve($property, $grantId);
        if ($stay === null) {
            $request->session()->forget($key);
            abort(404);
        }

        $request->attributes->set(self::STAY, $stay);
        $request->attributes->set(self::GRANT_ID, $grantId);

        return $next($request);
    }

    public static function stay(Request $request): ReservationUnit
    {
        $stay = $request->attributes->get(self::STAY);
        abort_unless($stay instanceof ReservationUnit, 404);

        return $stay;
    }

    public static function grantId(Request $request): int
    {
        $grantId = $request->attributes->get(self::GRANT_ID);
        abort_unless(is_int($grantId), 404);

        return $grantId;
    }

    public static function sessionKey(Property $property): string
    {
        return 'self-check-in.grants.'.$property->id;
    }
}
