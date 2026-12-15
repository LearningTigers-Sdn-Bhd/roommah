import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import {
    reorder,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/DiscountController';
import { Can } from '@/components/app/can';
import { CatalogueNav } from '@/components/app/catalogue-nav';
import { PageHeader } from '@/components/app/page-header';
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
import { DiscountDialog } from '@/features/catalogues/discount-dialog';
import { DiscountTable } from '@/features/catalogues/discount-table';
import type {
    DiscountRecord,
    EnumChoice,
    TransactionCodeOption,
} from '@/features/catalogues/types';
import { useSetupAccess } from '@/hooks/use-setup-access';

type Props = {
    discounts: DiscountRecord[];
    types: EnumChoice[];
    scopes: EnumChoice[];
    charges: TransactionCodeOption[];
    currency: string;
    currencyDecimals: number;
};

type DialogState =
    | { mode: 'edit'; discount?: DiscountRecord }
    | { mode: 'archive'; discount: DiscountRecord };

export default function Discounts({
    discounts,
    types,
    scopes,
    charges,
    currency,
    currencyDecimals,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [archiving, setArchiving] = useState(false);

    function handleMove(index: number, direction: -1 | 1) {
        const target = index + direction;
        if (target < 0 || target >= discounts.length) return;
        const ids = discounts.map((d) => d.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.put(
            reorder.url(propertyCode),
            { discount_ids: ids },
            { preserveScroll: true },
        );
    }

    function confirmArchive(discount: DiscountRecord) {
        setArchiving(true);
        router.put(
            update.url({ property: propertyCode, discount: discount.id }),
            {
                name: discount.name,
                code: discount.code,
                type: discount.type,
                value: discount.value,
                allow_override: discount.allow_override,
                scope: discount.scope,
                active: false,
                transaction_code_ids: discount.selected_transaction_code_ids,
            },
            {
                preserveScroll: true,
                onSuccess: () => setDialog(null),
                onFinish: () => setArchiving(false),
            },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Discounts" />
            <CatalogueNav />
            <PageHeader
                title="Discounts"
                description="Manage percentage and fixed discounts available to staff."
                actions={
                    editable && (
                        <Can permission="settings.manage">
                            <Button onClick={() => setDialog({ mode: 'edit' })}>
                                <Plus />
                                Add discount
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
            <DiscountTable
                discounts={discounts}
                currency={currency}
                currencyDecimals={currencyDecimals}
                editable={editable}
                onEdit={(discount) => setDialog({ mode: 'edit', discount })}
                onArchive={(discount) =>
                    setDialog({ mode: 'archive', discount })
                }
                onMove={handleMove}
            />
            {editable && dialog?.mode === 'edit' && (
                <DiscountDialog
                    property={propertyCode}
                    discount={dialog.discount}
                    types={types}
                    scopes={scopes}
                    charges={charges}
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
                                Archive {dialog.discount.name}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                Archiving disables this discount for new
                                postings while preserving past folio entries.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={archiving}>
                                Cancel
                            </AlertDialogCancel>
                            <Button
                                variant="destructive"
                                disabled={archiving}
                                onClick={() => confirmArchive(dialog.discount)}
                            >
                                Archive discount
                            </Button>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            )}
        </div>
    );
}
