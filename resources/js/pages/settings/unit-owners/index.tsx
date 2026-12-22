import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    Archive,
    DoorOpen,
    Ellipsis,
    Landmark,
    Mail,
    Pencil,
    Plus,
} from 'lucide-react';
import { useState } from 'react';
import { show as configRoute } from '@/actions/App/Http/Controllers/Owners/OwnerSettingsController';
import {
    destroy as archiveOwner,
    index as ownersRoute,
} from '@/actions/App/Http/Controllers/Owners/UnitOwnerController';
import { resend } from '@/actions/App/Http/Controllers/Owners/UnitOwnerLoginController';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { StatusBadge } from '@/components/app/status-badge';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { OwnerBankDialog } from '@/features/unit-owners/owner-bank-dialog';
import { OwnerUnitsDialog } from '@/features/unit-owners/owner-units-dialog';
import type { OwnableRoom, UnitOwnerRow } from '@/features/unit-owners/types';
import { UnitOwnerDialog } from '@/features/unit-owners/unit-owner-dialog';
import { useSetupAccess } from '@/hooks/use-setup-access';

type Option = { value: string; label: string };

type Props = {
    owners: UnitOwnerRow[];
    rooms: OwnableRoom[];
    kinds: Option[];
    genders: Option[];
    defaultShare: string | null;
    today: string;
};

type DialogState =
    | { mode: 'edit'; owner?: UnitOwnerRow }
    | { mode: 'units' | 'bank'; ownerId: number }
    | { mode: 'archive'; owner: UnitOwnerRow };

export default function SettingsUnitOwnersIndex({
    owners,
    rooms,
    kinds,
    genders,
    defaultShare,
    today,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [archiving, setArchiving] = useState(false);
    // Read from the latest owners, so the open dialog shows what was just saved.
    const managed =
        dialog && 'ownerId' in dialog
            ? owners.find((owner) => owner.id === dialog.ownerId)
            : undefined;

    const columns: ColumnDef<UnitOwnerRow>[] = [
        {
            accessorKey: 'name',
            header: 'Owner',
            cell: ({ row: { original: o } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{o.name}</p>
                    <p className="text-xs text-muted-foreground">
                        {o.email ?? '—'} ·{' '}
                        {kinds.find((kind) => kind.value === o.kind)?.label ??
                            o.kind}
                    </p>
                </div>
            ),
        },
        {
            id: 'units',
            header: 'Units',
            cell: ({ row: { original: o } }) => {
                const held = o.units.filter(
                    (unit) => !unit.endsOn || unit.endsOn >= today,
                );

                return held.length > 0 ? (
                    <span>
                        {[...new Set(held.map((u) => u.roomNumber))].join(', ')}
                    </span>
                ) : (
                    <span className="text-muted-foreground">None</span>
                );
            },
        },
        {
            id: 'portal',
            header: 'Portal',
            cell: ({ row: { original: o } }) =>
                o.loginStatus ? (
                    <StatusBadge
                        tone={
                            o.loginStatus === 'active' ? 'success' : 'neutral'
                        }
                    >
                        <span className="capitalize">{o.loginStatus}</span>
                    </StatusBadge>
                ) : (
                    <span className="text-muted-foreground">No login</span>
                ),
        },
    ];

    if (editable) {
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: o } }) => (
                <div className="flex justify-end gap-1">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        aria-label={`Units of ${o.name}`}
                        onClick={() =>
                            setDialog({ mode: 'units', ownerId: o.id })
                        }
                    >
                        <DoorOpen />
                        Units
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                aria-label={`More actions for ${o.name}`}
                            >
                                <Ellipsis />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                onSelect={() =>
                                    setDialog({ mode: 'edit', owner: o })
                                }
                            >
                                <Pencil />
                                Edit owner
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() =>
                                    setDialog({ mode: 'bank', ownerId: o.id })
                                }
                            >
                                <Landmark />
                                Bank details
                            </DropdownMenuItem>
                            {o.canResend && (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        router.post(
                                            resend.url({
                                                property: propertyCode,
                                                unitOwner: o.id,
                                            }),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Mail />
                                    Resend invitation
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                onSelect={() =>
                                    setDialog({ mode: 'archive', owner: o })
                                }
                            >
                                <Archive />
                                Archive
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            ),
        });
    }

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Unit owners" />
            <PropertySettingsNav />
            <PageHeader
                title="Unit owners"
                description="Manage property unit owners, portal access and revenue-share settings."
                actions={
                    editable && (
                        <Button onClick={() => setDialog({ mode: 'edit' })}>
                            <Plus />
                            Add unit owner
                        </Button>
                    )
                }
            />
            <div className="flex flex-wrap gap-1.5">
                <Link
                    href={ownersRoute.url(propertyCode)}
                    aria-current="page"
                    className="rounded-md border border-primary bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground"
                >
                    Owners
                </Link>
                <Link
                    href={configRoute.url(propertyCode)}
                    className="rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                >
                    Configuration
                </Link>
            </div>
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <DataTable
                label="Unit owners"
                data={owners}
                columns={columns}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        title="No unit owners yet"
                        description="Add a unit owner to link rooms and generate monthly statements."
                    />
                }
            />
            {editable && dialog?.mode === 'edit' && (
                <UnitOwnerDialog
                    property={propertyCode}
                    owner={dialog.owner}
                    kinds={kinds}
                    genders={genders}
                    onClose={() => setDialog(null)}
                />
            )}
            {editable && managed && dialog?.mode === 'units' && (
                <OwnerUnitsDialog
                    property={propertyCode}
                    owner={managed}
                    rooms={rooms}
                    defaultShare={defaultShare}
                    today={today}
                    onClose={() => setDialog(null)}
                />
            )}
            {editable && managed && dialog?.mode === 'bank' && (
                <OwnerBankDialog
                    property={propertyCode}
                    owner={managed}
                    onClose={() => setDialog(null)}
                />
            )}
            {editable && dialog?.mode === 'archive' && (
                <AlertDialog
                    open
                    onOpenChange={(open) => {
                        if (!open && !archiving) setDialog(null);
                    }}
                >
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Archive {dialog.owner.name}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                Archiving keeps past owner statements and
                                payouts intact while hiding this owner from
                                active assignments.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={archiving}>
                                Cancel
                            </AlertDialogCancel>
                            <Button
                                variant="destructive"
                                disabled={archiving}
                                onClick={() => {
                                    setArchiving(true);
                                    router.delete(
                                        archiveOwner.url({
                                            property: propertyCode,
                                            unitOwner: dialog.owner.id,
                                        }),
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => setDialog(null),
                                            onFinish: () => setArchiving(false),
                                        },
                                    );
                                }}
                            >
                                Archive owner
                            </Button>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            )}
        </div>
    );
}
