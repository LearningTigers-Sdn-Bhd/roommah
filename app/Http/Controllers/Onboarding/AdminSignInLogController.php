<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Data\Onboarding\AdminSignInEventData;
use App\Enums\Accounts\SignInResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\AdminSignInLogRequest;
use App\Models\Accounts\SignInEvent;
use App\Services\Accounts\NetworkNames;
use App\Services\Onboarding\SignInLogDirectory;
use Inertia\Inertia;
use Inertia\Response;

final class AdminSignInLogController extends Controller
{
    public function __invoke(AdminSignInLogRequest $request, SignInLogDirectory $directory, NetworkNames $networks): Response
    {
        $log = $directory->paginate($request->search(), $request->result(), $request->propertyId(), $request->fromDate(), $request->toDate(), $request->oldestFirst(), $request->perPage());

        return Inertia::render('admin/sign-in-log/index', [
            'events' => $log['events']->through(static fn (SignInEvent $event): AdminSignInEventData => AdminSignInEventData::fromModel($event, $networks)),
            'counts' => $log['counts'],
            'filters' => [
                'search' => $request->search(),
                'result' => $request->result()?->value,
                'property' => $request->propertyId(),
                'sort' => $request->sort(),
                'from' => $request->fromDate(),
                'to' => $request->toDate(),
            ],
            'properties' => fn (): array => $directory->propertyOptions(),
            'results' => array_map(
                static fn (SignInResult $result): array => ['value' => $result->value, 'label' => $result->label()],
                SignInResult::cases(),
            ),
        ]);
    }
}
