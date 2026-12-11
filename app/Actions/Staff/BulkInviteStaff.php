<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use App\Services\Staff\RoleGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class BulkInviteStaff
{
    public const int MAX_ROWS = 50;

    public function __construct(
        private RoleGuard $roleGuard,
    ) {}

    /**
     * Invite up to 50 staff members atomically. One invalid row saves none.
     *
     * @param  list<array{email: string, role_id: int}>  $rows
     * @return list<StaffInvitation>
     */
    public function __invoke(Property $property, User $inviter, array $rows): array
    {
        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            throw ActionRefused::because(
                __('Provide between 1 and :max staff rows to invite.', ['max' => self::MAX_ROWS]),
                'invalid_bulk_invite_count',
            );
        }

        /** @var list<array{invitation: StaffInvitation, token: string}> $created */
        $created = DB::transaction(function () use ($property, $inviter, $rows): array {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $roleIds = array_values(array_unique(array_column($rows, 'role_id')));
            $roles = Role::query()
                ->where('property_id', $property->id)
                ->whereIn('id', $roleIds)
                ->with('permissions')
                ->get()
                ->keyBy('id');

            $seenEmails = [];
            $prepared = [];

            foreach ($rows as $index => $row) {
                $email = Str::lower(trim($row['email']));
                $rowNum = $index + 1;

                if (isset($seenEmails[$email])) {
                    throw ActionRefused::because(
                        __('Row :row duplicates an email address in this batch.', ['row' => $rowNum]),
                        'duplicate_batch_email',
                    );
                }

                $seenEmails[$email] = true;

                $role = $roles->get($row['role_id']);

                if (! $role instanceof Role) {
                    throw ActionRefused::because(
                        __('Row :row references a role that does not belong to this property.', ['row' => $rowNum]),
                        'invalid_role_id',
                    );
                }

                if (! $this->roleGuard->canAssignRole($property, $inviter, $role)) {
                    throw ActionRefused::because(
                        __('You do not have permission to assign the role in row :row.', ['row' => $rowNum]),
                        'role_assignment_refused',
                        403,
                    );
                }

                $prepared[] = ['email' => $email, 'role' => $role, 'row' => $rowNum];
            }

            $emails = array_keys($seenEmails);

            $existingAccount = User::query()
                ->whereIn(DB::raw('lower(email)'), $emails)
                ->exists();

            if ($existingAccount) {
                throw ActionRefused::because(
                    __('One or more email addresses already belong to an existing account.'),
                    'email_already_registered',
                );
            }

            $existingInvite = $property->staffInvitations()
                ->open()
                ->whereIn('email', $emails)
                ->exists();

            if ($existingInvite) {
                throw ActionRefused::because(
                    __('One or more email addresses already have an open invitation at this property.'),
                    'invitation_already_open',
                );
            }

            $results = [];

            foreach ($prepared as $item) {
                $token = Str::random(48);

                $invitation = $property->staffInvitations()->create([
                    'email' => $item['email'],
                    'role_id' => $item['role']->id,
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
                    'last_sent_at' => now(),
                    'invited_by' => $inviter->id,
                ]);

                activity()
                    ->performedOn($invitation)
                    ->causedBy($inviter)
                    ->event('staff.invited')
                    ->withProperties(['role' => $item['role']->name, 'bulk' => true])
                    ->tap(function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })
                    ->log('Staff invited');

                $results[] = ['invitation' => $invitation, 'token' => $token];
            }

            return $results;
        });

        $invitations = [];

        foreach ($created as $item) {
            $invitation = $item['invitation']->load(['property', 'role']);
            Notification::route('mail', $invitation->email)
                ->notify(new StaffInvitationNotification($invitation, $item['token']));
            $invitations[] = $invitation;
        }

        return $invitations;
    }
}
