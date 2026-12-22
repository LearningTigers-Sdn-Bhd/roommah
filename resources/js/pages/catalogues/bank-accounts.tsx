import { Head, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Archive, ArrowDown, ArrowUp, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import {
    reorder,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/BankAccountController';
import { Can } from '@/components/app/can';
import { CatalogueNav } from '@/components/app/catalogue-nav';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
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
import { BankAccountDialog } from '@/features/catalogues/bank-account-dialog';
import type { BankAccountRecord } from '@/features/catalogues/types';
import { useSetupAccess } from '@/hooks/use-setup-access';

type Props = {
    accounts: BankAccountRecord[];
};

type DialogState =
    | { mode: 'edit'; account?: BankAccountRecord }
    | { mode: 'archive'; account: BankAccountRecord };

export default function BankAccounts({ accounts }: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [archiving, setArchiving] = useState(false);

    function handleMove(index: number, direction: -1 | 1) {
        const target = index + direction;
        if (target < 0 || target >= accounts.length) return;
        const ids = accounts.map((a) => a.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.put(
            reorder.url(propertyCode),
            { bank_account_ids: ids },
            { preserveScroll: true },
        );
    }

    function confirmArchive(account: BankAccountRecord) {
        setArchiving(true);
        router.put(
            update.url({ property: propertyCode, bankAccount: account.id }),
            {
                bank_name: account.bank_name,
                account_name: account.account_name,
                account_number: account.account_number,
                swift_code: account.swift_code,
                active: false,
            },
            {
                preserveScroll: true,
                onSuccess: () => setDialog(null),
                onFinish: () => setArchiving(false),
            },
        );
    }

    const columns: ColumnDef<BankAccountRecord>[] = [
        {
            accessorKey: 'bank_name',
            header: 'Bank',
            cell: ({ row: { original: a } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{a.bank_name}</p>
                    <p className="text-xs text-muted-foreground">
                        {a.account_name}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'account_number',
            header: 'Account number',
            cell: ({ row: { original: a } }) => (
                <div className="space-y-0.5 font-mono text-xs">
                    <p>{a.account_number}</p>
                    {a.swift_code && (
                        <p className="text-muted-foreground">
                            SWIFT: {a.swift_code}
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'active',
            header: 'Status',
            cell: ({ row }) =>
                row.original.active ? (
                    <StatusBadge tone="success">Active</StatusBadge>
                ) : (
                    <StatusBadge>Archived</StatusBadge>
                ),
        },
    ];

    if (editable) {
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row }) => {
                const a = row.original;
                return (
                    <div className="flex flex-wrap justify-end gap-1">
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === 0}
                            aria-label={`Move ${a.bank_name} up`}
                            onClick={() => handleMove(row.index, -1)}
                        >
                            <ArrowUp className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === accounts.length - 1}
                            aria-label={`Move ${a.bank_name} down`}
                            onClick={() => handleMove(row.index, 1)}
                        >
                            <ArrowDown className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                setDialog({ mode: 'edit', account: a })
                            }
                        >
                            <Pencil />
                            Edit
                        </Button>
                        {a.active && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    setDialog({ mode: 'archive', account: a })
                                }
                            >
                                <Archive />
                                Archive
                            </Button>
                        )}
                    </div>
                );
            },
        });
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Bank accounts" />
            <CatalogueNav />
            <PageHeader
                title="Bank accounts"
                description="Manage bank accounts printed on invoices and transfer instructions."
                actions={
                    editable && (
                        <Can permission="settings.manage">
                            <Button onClick={() => setDialog({ mode: 'edit' })}>
                                <Plus />
                                Add bank account
                            </Button>
                        </Can>
                    )
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <DataTable
                label="Bank accounts"
                data={accounts}
                columns={columns}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        title="No bank accounts yet"
                        description={
                            editable
                                ? 'Add a bank account to include payment details on invoices.'
                                : undefined
                        }
                    />
                }
            />
            {editable && dialog?.mode === 'edit' && (
                <BankAccountDialog
                    property={propertyCode}
                    account={dialog.account}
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
                                Archive {dialog.account.bank_name}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                Archiving hides this bank account from new
                                invoices. You can re-enable it anytime by
                                editing it.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={archiving}>
                                Cancel
                            </AlertDialogCancel>
                            <Button
                                variant="destructive"
                                disabled={archiving}
                                onClick={() => confirmArchive(dialog.account)}
                            >
                                Archive account
                            </Button>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            )}
        </div>
    );
}
