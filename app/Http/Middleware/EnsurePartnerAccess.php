<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Platform\Partner;
use App\Models\User;
use App\Services\Platform\PartnerAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePartnerAccess
{
    public const string PARTNER = 'activePartner';

    public function __construct(private readonly PartnerAccess $access) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $partner = $actor instanceof User ? $this->access->activeFor($actor) : null;
        abort_unless($partner instanceof Partner, 404);
        $request->attributes->set(self::PARTNER, $partner);

        return $next($request);
    }
}
