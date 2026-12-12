<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Guests\Guest;
use App\Support\Toast;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A guest that was merged into another guest is hidden. Opening its page goes to the survivor;
 * any other request to it answers 404. Merging always points to the final guest, so one redirect suffices.
 */
final class EnsureGuestIsNotMerged
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guest = $request->route('guest');

        if (! $guest instanceof Guest || $guest->merged_into_id === null) {
            return $next($request);
        }

        $survivor = Guest::query()
            ->where('property_id', $guest->property_id)
            ->find($guest->merged_into_id);

        abort_if($survivor === null || ! $request->isMethod('GET'), 404);

        Toast::info(__(':name was merged into :survivor.', [
            'name' => $guest->full_name,
            'survivor' => $survivor->full_name,
        ]));

        $route = $request->route();
        $routeName = $route?->getName();

        abort_if($route === null || $routeName === null, 404);

        return redirect()->route($routeName, [...$route->parameters(), 'guest' => $survivor]);
    }
}
