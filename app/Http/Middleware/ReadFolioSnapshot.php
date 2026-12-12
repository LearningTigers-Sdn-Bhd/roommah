<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\FolioReadSnapshot;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReadFolioSnapshot
{
    public function __construct(private FolioReadSnapshot $snapshot) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->snapshot->run(static fn (): Response => $next($request));
    }
}
