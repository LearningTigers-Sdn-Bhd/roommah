import { Head, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Archive, ArrowDown, ArrowUp, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import {
    reorder,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/PaymentMethodController';
import { Can } from '@/components/app/can';
import { CatalogueNav } from '@/components/app/catalogue-nav';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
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
import { PaymentMethodDialog } from '@/features/catalogues/payment-method-dialog';
import type {
    ChargeItemOption,
    EnumChoice,
    PaymentMethodRecord,
} from '@/features/catalogues/types';
import { useSetupAccess } from '@/hooks/use-setup-access';

type Props = {
    methods: PaymentMethodRecord[];
    types: EnumChoice[];
    surchargeTypes: EnumChoice[];
    chargeItems: ChargeItemOption[];
    currency: string;
    currencyDecimals: number;
};

type DialogState =
    | { mode: 'edit'; method?: PaymentMethodRecord }
    | { mode: 'archive'; method: PaymentMethodRecord };

export default function PaymentMethods({
    methods,
    types,
    surchargeTypes,
    chargeItems,
    currency,
    currencyDecimals,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [archiving, setArchiving] = useState(false);

    function handleMove(index: number, direction: -1 | 1) {
        const target = index + direction;
        if (target < 0 || target >= methods.length) return;
        const ids = methods.map((m) => m.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.put(
            reorder.url(propertyCode),
            { payment_method_ids: ids },
            { preserveScroll: true },
        );
    }

    function confirmArchive(method: PaymentMethodRecord) {
        setArchiving(true);
        router.put(
            update.url({ property: propertyCode, paymentMethod: method.id }),
            {
                name: method.name,
                code: method.code,
                surcharge_type: method.surcharge_type,
                surcharge_value: method.surcharge_value,
                surcharge_charge_item_id: method.surcharge_charge_item_id,
                requires_reference: method.requires_reference,
                active: false,
            },
            {
                preserveScroll: true,
                onSuccess: () => setDialog(null),
                onFinish: () => setArchiving(false),
            },
        );
    }

    const columns: ColumnDef<PaymentMethodRecord>[] = [
        {
            accessorKey: 'name',
            header: 'Method',
            cell: ({ row: { original: m } }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{m.name}</p>
                    <p className="font-mono text-xs text-muted-foreground">
                        {m.code} · {m.type_label}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'surcharge_type',
            header: 'Surcharge',
            cell: ({ row: { original: m } }) =>
                m.surcharge_type === 'none' ? (
                    <span className="text-muted-foreground">None</span>
                ) : (
                    <div className="space-y-0.5 tabular-nums">
                        {m.surcharge_type === 'percent' ? (
                            `${m.surcharge_value ?? '0'}%`
                        ) : m.surcharge_value ? (
                            <MoneyText
                                amount={m.surcharge_value}
                                currency={currency}
                                decimals={currencyDecimals}
                            />
                        ) : (
                            '—'
                        )}
                        {m.surcharge_charge_item_name && (
                            <p className="text-xs text-muted-foreground">
                                {m.surcharge_charge_item_name}
                            </p>
                        )}
                    </div>
                ),
        },
        {
            accessorKey: 'active',
            header: 'Status',
            cell: ({ row: { original: m } }) => (
                <div className="flex flex-wrap gap-1">
                    {m.active ? (
                        <StatusBadge tone="success">Active</StatusBadge>
                    ) : (
                        <StatusBadge>Archived</StatusBadge>
                    )}
                    {m.requires_reference && (
                        <StatusBadge tone="neutral">Reference req.</StatusBadge>
                    )}
                </div>
            ),
        },
    ];

    if (editable) {
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row }) => {
                const m = row.original;
                const systemLocked =
                    m.type === 'old_system' || m.type === 'online';
                return (
                    <div className="flex flex-wrap justify-end gap-1">
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === 0}
                            aria-label={`Move ${m.name} up`}
                            onClick={() => handleMove(row.index, -1)}
                        >
                            <ArrowUp className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={row.index === methods.length - 1}
                            aria-label={`Move ${m.name} down`}
                            onClick={() => handleMove(row.index, 1)}
                        >
                            <ArrowDown className="size-4" />
                        </Button>
                        {!systemLocked && (
                            <>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setDialog({ mode: 'edit', method: m })
                                    }
                                >
                                    <Pencil />
                                    Edit
                                </Button>
                                {m.active && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setDialog({
                                                mode: 'archive',
                                                method: m,
                                            })
                                        }
                                    >
                                        <Archive />
                                        Archive
                                    </Button>
                                )}
                            </>
                        )}
                    </div>
                );
            },
        });
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Payment methods" />
            <CatalogueNav />
            <PageHeader
                title="Payment methods"
                description="Manage accepted payment methods, reference requirements and surcharges."
                actions={
                    editable && (
                        <Can permission="settings.manage">
                            <Button onClick={() => setDialog({ mode: 'edit' })}>
                                <Plus />
                                Add payment method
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
                label="Payment methods"
                data={methods}
                columns={columns}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        title="No payment methods yet"
                        description={
                            editable
                                ? 'Add a payment method to record folio payments.'
                                : undefined
                        }
                    />
                }
            />
            {editable && dialog?.mode === 'edit' && (
                <PaymentMethodDialog
                    property={propertyCode}
                    method={dialog.method}
                    types={types}
                    surchargeTypes={surchargeTypes}
                    chargeItems={chargeItems}
                    currency={currency}
                    currencyDecimals={currencyDecimals}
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
                                Archive {dialog.method.name}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                Archiving hides this payment method for new
                                payments while keeping past ledger entries
                                intact.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={archiving}>
                                Cancel
                            </AlertDialogCancel>
                            <Button
                                variant="destructive"
                                disabled={archiving}
                                onClick={() => confirmArchive(dialog.method)}
                            >
                                Archive method
                            </Button>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            )}
        </div>
    );
}
