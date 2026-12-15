<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Property\Property;
use App\Services\Folio\FolioReadSnapshot;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReadFolioSnapshot
{
    public function __construct(private FolioReadSnapshot $snapshot) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');
        abort_unless($property instanceof Property, 404);

        return $this->snapshot->run($property, static fn (): Response => $next($request));
    }
}
