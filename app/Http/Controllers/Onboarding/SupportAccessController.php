<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\EndSupportAccess;
use App\Actions\Onboarding\StartSupportAccess;
use App\Enums\Platform\SupportReason;
use App\Enums\Property\PropertyStatus;
use App\Http\Requests\Onboarding\StartSupportAccessRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\SupportAccess;
use App\Services\Staff\PropertyStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class SupportAccessController
{
    public function options(Request $request, Property $property, SupportAccess $access, PropertyStaff $team): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($access->mayView($actor, $property), 404);
        $allowed = $access->isAllowed($actor, $property);

        $staff = [];
        if ($allowed) {
            $members = $access->availableStaff($property, $actor)->orderBy('name')->orderBy('id')->get(['id', 'name']);
            $roles = $team->rolesByUserId($property, array_values(array_map('intval', $members->modelKeys())));
            foreach ($members as $member) {
                $staff[] = ['id' => $member->id, 'name' => $member->name, 'role' => $roles[$member->id]->name ?? null, 'isOwner' => isset($roles[$member->id]) && $roles[$member->id]->isOwner()];
            }
        }

        return response()->json([
            'allowed' => $allowed,
            'staff' => $staff,
            'reasons' => array_column(SupportReason::cases(), 'value'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function start(StartSupportAccessRequest $request, Property $property, SupportAccess $access, StartSupportAccess $start): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($access->mayView($actor, $property), 404);
        $session = $start($actor, $property, (int) $request->validated('staff_id'), SupportReason::from((string) $request->validated('reason')), $request->validated('note'));
        $request->session()->regenerate();
        $request->session()->put(SupportAccess::SESSION_KEY, $session->id);

        return $property->status === PropertyStatus::Live
            ? to_route('property.dashboard', $property)
            : to_route('property.onboarding.show', $property);
    }

    public function end(Request $request, EndSupportAccess $end, SupportAccess $access): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $id = $request->session()->pull(SupportAccess::SESSION_KEY);
        $property = is_int($id) ? $access->openSession($id, $actor)?->property : null;
        if (is_int($id)) {
            $end($actor, $id);
            $request->session()->regenerate();
        }

        if ($property !== null && $access->mayView($actor, $property)) {
            return to_route($actor->isPlatformAdmin() ? 'admin.properties.show' : 'partner.properties.show', $property);
        }

        return $actor->isPlatformAdmin() ? to_route('admin.dashboard') : to_route('partner.index');
    }
}
