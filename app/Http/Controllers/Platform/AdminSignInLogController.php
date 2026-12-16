<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Data\Platform\AdminSignInEventData;
use App\Enums\Accounts\SignInResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AdminSignInLogRequest;
use App\Models\Accounts\SignInEvent;
use App\Services\Platform\SignInLogDirectory;
use Inertia\Inertia;
use Inertia\Response;

final class AdminSignInLogController extends Controller
{
    public function __invoke(AdminSignInLogRequest $request, SignInLogDirectory $directory): Response
    {
        $events = $directory
            ->paginate($request->search(), $request->result(), $request->fromDate(), $request->toDate())
            ->through(static fn (SignInEvent $event): AdminSignInEventData => AdminSignInEventData::fromModel($event));

        return Inertia::render('admin/sign-in-log/index', [
            'events' => $events,
            'counts' => $directory->resultCounts(),
            'filters' => [
                'search' => $request->search(),
                'result' => $request->result()?->value,
                'from' => $request->fromDate(),
                'to' => $request->toDate(),
            ],
            'results' => array_map(
                static fn (SignInResult $result): array => ['value' => $result->value, 'label' => $result->label()],
                SignInResult::cases(),
            ),
        ]);
    }
}
