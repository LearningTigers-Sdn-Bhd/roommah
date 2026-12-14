<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\EndSupportAccess;
use App\Actions\Onboarding\StartSupportAccess;
use App\Data\Property\PropertySummaryData;
use App\Enums\Platform\SupportReason;
use App\Enums\Property\PropertyStatus;
use App\Http\Requests\Onboarding\StartSupportAccessRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\SupportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SupportAccessController
{
    public function show(Request $request, Property $property, SupportAccess $access): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($access->mayView($actor, $property), 404);
        $allowed = $access->isAllowed($actor, $property);

        return Inertia::render('support/view-as', [
            'property' => PropertySummaryData::fromProperty($property),
            'allowed' => $allowed,
            'staff' => $allowed ? $access->availableStaff($property, $actor)->orderBy('name')->orderBy('id')->get(['id', 'name'])->map->only(['id', 'name']) : [],
            'reasons' => array_column(SupportReason::cases(), 'value'),
        ]);
    }

    public function start(StartSupportAccessRequest $request, Property $property, SupportAccess $access, StartSupportAccess $start): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($access->mayView($actor, $property), 404);
        $session = $start($actor, $property, (int) $request->validated('staff_id'), SupportReason::from((string) $request->validated('reason')));
        $request->session()->regenerate();
        $request->session()->put(SupportAccess::SESSION_KEY, $session->id);

        return $property->status === PropertyStatus::Live
            ? to_route('property.dashboard', $property)
            : to_route('property.onboarding.show', $property);
    }

    public function end(Request $request, EndSupportAccess $end): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $id = $request->session()->pull(SupportAccess::SESSION_KEY);
        if (is_int($id)) {
            $end($actor, $id);
            $request->session()->regenerate();
        }

        return $actor->isPlatformAdmin() ? to_route('admin.dashboard') : to_route('partner.index');
    }
}
