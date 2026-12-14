<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Reports\ReportKey;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reports\ReportRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every report route: an unknown report, or one that is open for another property only, answers 404; a report
 * the user may not see answers 403. The identity reports need `guests.view-documents` on top of `reports.view`. The
 * report comes from the `{report}` parameter, so the shared export and layout routes protect the same way as a page.
 */
final class EnsureReportIsAvailable
{
    public function __construct(private ReportRegistry $registry) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $parameter = $request->route('report');
        $key = $parameter instanceof ReportKey ? $parameter : ReportKey::tryFrom((string) $parameter);
        $property = $request->route('property');

        abort_unless($key !== null && $property instanceof Property && $this->registry->has($key), 404);

        $definition = $this->registry->definition($key);
        abort_unless($definition->available($property), 404);

        $user = $request->user();

        if ($definition->needsDocumentPermission() && (! $user instanceof User || ! $user->can(PermissionEnum::GuestsViewDocuments->value))) {
            abort(403);
        }

        return $next($request);
    }
}
