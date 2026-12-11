<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\BulkInviteStaff;
use App\Actions\Staff\InviteStaff;
use App\Actions\Staff\ResendStaffInvitation;
use App\Actions\Staff\RevokeStaffInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\BulkInviteStaffRequest;
use App\Http\Requests\Staff\InviteStaffRequest;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class StaffInvitationController extends Controller
{
    public function store(
        InviteStaffRequest $request,
        Property $property,
        InviteStaff $inviteStaff,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $role = Role::query()
            ->where('property_id', $property->id)
            ->findOrFail((int) $validated['role_id']);

        $invitation = $inviteStaff($property, $actor, (string) $validated['email'], $role);

        Toast::success(__('Invitation sent to :email.', ['email' => $invitation->email]));

        return to_route('property.settings.staff.invited', ['property' => $property->code]);
    }

    public function bulkStore(
        BulkInviteStaffRequest $request,
        Property $property,
        BulkInviteStaff $bulkInviteStaff,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{rows: list<array{email: string, role_id: int|string}>} $validated */
        $validated = $request->validated();

        $rows = array_map(static fn (array $row): array => [
            'email' => $row['email'],
            'role_id' => (int) $row['role_id'],
        ], $validated['rows']);

        $invitations = $bulkInviteStaff($property, $actor, $rows);

        Toast::success(__(':count invitations sent.', ['count' => count($invitations)]));

        return to_route('property.settings.staff.invited', ['property' => $property->code]);
    }

    public function resend(
        Request $request,
        Property $property,
        StaffInvitation $staffInvitation,
        ResendStaffInvitation $resendInvitation,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $resendInvitation($actor, $property, $staffInvitation);

        Toast::success(__('Invitation resent to :email.', ['email' => $staffInvitation->email]));

        return to_route('property.settings.staff.invited', ['property' => $property->code]);
    }

    public function destroy(
        Request $request,
        Property $property,
        StaffInvitation $staffInvitation,
        RevokeStaffInvitation $revokeInvitation,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $revokeInvitation($actor, $property, $staffInvitation);

        Toast::success(__('Invitation cancelled for :email.', ['email' => $staffInvitation->email]));

        return to_route('property.settings.staff.invited', ['property' => $property->code]);
    }
}
