import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { MailPlus, RefreshCw, RotateCcw, UserX, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    assignRole,
    deactivate,
    deactivated as deactivatedRoute,
    index as activeRoute,
    invited as invitedRoute,
    reactivate,
} from '@/actions/App/Http/Controllers/Staff/StaffController';
import {
    destroy as revokeInvitation,
    resend as resendInvitation,
} from '@/actions/App/Http/Controllers/Staff/StaffInvitationController';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { EnumSelect } from '@/components/app/enum-select';
import { ConfirmButton } from '@/components/app/confirm-button';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { InviteStaffDialog } from '@/features/staff/invite-staff-dialog';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { cn } from '@/lib/utils';

type StaffMember = {
    id: number;
    name: string;
    email: string;
    role_id: number | null;
    role_name: string | null;
    is_owner: boolean;
    deactivated_at: string | null;
    created_at: string;
};

type StaffInvitation = {
    id: number;
    email: string;
    role_id: number;
    role_name: string;
    expires_at: string;
    is_expired: boolean;
    last_sent_at: string;
};

type RoleOption = {
    id: number;
    name: string;
    is_owner: boolean;
};

type Props = {
    tab: 'active' | 'deactivated' | 'invited';
    staff?: StaffMember[];
    invitations?: StaffInvitation[];
    assignableRoles: RoleOption[];
};

export default function PropertySettingsStaff({
    tab,
    staff = [],
    invitations = [],
    assignableRoles,
}: Props) {
    const { auth } = usePage().props;
    const { propertyCode, locked, editable } = useSetupAccess('staff.manage');
    const [inviteOpen, setInviteOpen] = useState(false);

    const assignableRoleIds = useMemo(
        () => new Set(assignableRoles.map((r) => r.id)),
        [assignableRoles],
    );
    const activeOwnerCount = useMemo(
        () => staff.filter((m) => m.is_owner && !m.deactivated_at).length,
        [staff],
    );

    const roleOptions = assignableRoles.map((r) => ({
        value: String(r.id),
        label: r.name,
    }));

    const memberColumns: ColumnDef<StaffMember>[] = [
        {
            accessorKey: 'name',
            header: 'Staff member',
            cell: ({ row: { original: m } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">
                        {m.name}
                        {m.id === auth.user?.id && (
                            <span className="ml-1.5 text-xs text-muted-foreground">
                                (You)
                            </span>
                        )}
                    </p>
                    <p className="text-xs text-muted-foreground">{m.email}</p>
                </div>
            ),
        },
        {
            accessorKey: 'role_name',
            header: 'Role',
            cell: ({ row: { original: m } }) => {
                const isSelf = m.id === auth.user?.id;
                const canChangeRole =
                    editable &&
                    tab === 'active' &&
                    !isSelf &&
                    assignableRoles.length > 0 &&
                    (m.role_id === null || assignableRoleIds.has(m.role_id));

                if (!canChangeRole) {
                    return <span>{m.role_name ?? 'No role'}</span>;
                }

                return (
                    <div className="w-44">
                        <EnumSelect
                            aria-label={`Role for ${m.name}`}
                            value={m.role_id ? String(m.role_id) : ''}
                            options={roleOptions}
                            onValueChange={(value) =>
                                router.put(
                                    assignRole.url({
                                        property: propertyCode,
                                        user: m.id,
                                    }),
                                    { role_id: Number(value) },
                                    { preserveScroll: true },
                                )
                            }
                        />
                    </div>
                );
            },
        },
        {
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: m } }) => {
                if (!editable) return null;
                const isSelf = m.id === auth.user?.id;
                if (tab === 'active') {
                    const canDeactivate =
                        !isSelf &&
                        (m.role_id === null ||
                            assignableRoleIds.has(m.role_id)) &&
                        !(m.is_owner && activeOwnerCount <= 1);
                    if (!canDeactivate) return null;
                    return (
                        <div className="flex justify-end">
                            <ConfirmButton
                                size="sm"
                                variant="ghost"
                                title={`Deactivate ${m.name}?`}
                                description="They lose access to this property at once. You can reactivate them later."
                                confirmLabel="Deactivate"
                                onConfirm={() =>
                                    router.post(
                                        deactivate.url({
                                            property: propertyCode,
                                            user: m.id,
                                        }),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <UserX className="size-4" />
                                Deactivate
                            </ConfirmButton>
                        </div>
                    );
                }

                return (
                    <div className="flex justify-end">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    reactivate.url({
                                        property: propertyCode,
                                        user: m.id,
                                    }),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <RotateCcw className="size-4" />
                            Reactivate
                        </Button>
                    </div>
                );
            },
        },
    ];

    const invitationColumns: ColumnDef<StaffInvitation>[] = [
        {
            accessorKey: 'email',
            header: 'Email',
            cell: ({ row: { original: inv } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{inv.email}</p>
                    <p className="text-xs text-muted-foreground">
                        Role: {inv.role_name}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'expires_at',
            header: 'Expires',
            cell: ({ row: { original: inv } }) => (
                <div className="flex items-center gap-2">
                    <DateText value={inv.expires_at} />
                    {inv.is_expired && (
                        <StatusBadge tone="warning">Expired</StatusBadge>
                    )}
                </div>
            ),
        },
        {
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: inv } }) => {
                if (!editable || !assignableRoleIds.has(inv.role_id)) {
                    return null;
                }
                return (
                    <div className="flex justify-end gap-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    resendInvitation.url({
                                        property: propertyCode,
                                        staffInvitation: inv.id,
                                    }),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <RefreshCw className="size-4" />
                            Resend
                        </Button>
                        <ConfirmButton
                            size="sm"
                            variant="ghost"
                            title={`Revoke the invitation for ${inv.email}?`}
                            description="Their invitation link stops working."
                            confirmLabel="Revoke invitation"
                            onConfirm={() =>
                                router.delete(
                                    revokeInvitation.url({
                                        property: propertyCode,
                                        staffInvitation: inv.id,
                                    }),
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <X className="size-4" />
                            Revoke
                        </ConfirmButton>
                    </div>
                );
            },
        },
    ];

    const tabs = [
        { key: 'active', label: 'Active', href: activeRoute.url(propertyCode) },
        {
            key: 'invited',
            label: 'Invited',
            href: invitedRoute.url(propertyCode),
        },
        {
            key: 'deactivated',
            label: 'Deactivated',
            href: deactivatedRoute.url(propertyCode),
        },
    ] as const;

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Staff" />
            <PropertySettingsNav />
            <PageHeader
                title="Staff"
                description="Manage property team members, roles and open invitations."
                actions={
                    editable &&
                    assignableRoles.length > 0 && (
                        <Button onClick={() => setInviteOpen(true)}>
                            <MailPlus />
                            Invite staff
                        </Button>
                    )
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <div className="flex flex-wrap gap-1.5">
                {tabs.map((item) => (
                    <Link
                        key={item.key}
                        href={item.href}
                        aria-current={tab === item.key ? 'page' : undefined}
                        className={cn(
                            'rounded-md border px-3 py-1.5 text-sm font-medium transition-colors',
                            tab === item.key
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                        )}
                    >
                        {item.label}
                    </Link>
                ))}
            </div>

            {tab === 'invited' ? (
                <DataTable
                    label="Staff invitations"
                    data={invitations}
                    columns={invitationColumns}
                    getRowId={(row) => String(row.id)}
                    empty={<EmptyState title="No open invitations" />}
                />
            ) : (
                <DataTable
                    label="Staff members"
                    data={staff}
                    columns={memberColumns}
                    getRowId={(row) => String(row.id)}
                    empty={
                        <EmptyState
                            title={
                                tab === 'deactivated'
                                    ? 'No deactivated staff'
                                    : 'No staff members'
                            }
                        />
                    }
                />
            )}

            {inviteOpen && editable && (
                <InviteStaffDialog
                    property={propertyCode}
                    assignableRoles={assignableRoles}
                    onClose={() => setInviteOpen(false)}
                />
            )}
        </div>
    );
}
