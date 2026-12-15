import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import {
    reorder,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/ChargeItemController';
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
import { ChargeItemDialog } from '@/features/catalogues/charge-item-dialog';
import { ChargeItemTable } from '@/features/catalogues/charge-item-table';
import type {
    ChargeItemRecord,
    EnumChoice,
    PropertyAgeGroup,
    TaxOption,
} from '@/features/catalogues/types';
import { useSetupAccess } from '@/hooks/use-setup-access';

type Props = {
    items: ChargeItemRecord[];
    ageGroups: PropertyAgeGroup[];
    units: EnumChoice[];
    categories: EnumChoice[];
    taxOptions: TaxOption[];
    currency: string;
    currencyDecimals: number;
};

type DialogState =
    | { mode: 'edit'; item?: ChargeItemRecord }
    | { mode: 'archive'; item: ChargeItemRecord };

export default function ChargeItems({
    items,
    ageGroups,
    units,
    categories,
    taxOptions,
    currency,
    currencyDecimals,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [archiving, setArchiving] = useState(false);

    function handleMove(index: number, direction: -1 | 1) {
        const target = index + direction;
        if (target < 0 || target >= items.length) return;
        const ids = items.map((item) => item.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.put(
            reorder.url(propertyCode),
            { charge_item_ids: ids },
            { preserveScroll: true },
        );
    }

    function confirmArchive(item: ChargeItemRecord) {
        setArchiving(true);
        router.put(
            update.url({ property: propertyCode, chargeItem: item.id }),
            {
                name: item.name,
                code: item.code,
                category: item.category,
                description: item.description,
                default_amount: item.default_amount,
                charging_unit: item.charging_unit,
                allow_override: item.allow_override,
                auto_add: item.auto_add,
                auto_add_channels: item.auto_add_channels,
                housekeeping_item: item.housekeeping_item,
                active: false,
                tax_ids: item.tax_ids,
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
            <Head title="Charge items" />
            <CatalogueNav />
            <PageHeader
                title="Charge items"
                description="Manage folio extras, pricing units, child rates and tax assignments."
                actions={
                    editable && (
                        <Can permission="settings.manage">
                            <Button onClick={() => setDialog({ mode: 'edit' })}>
                                <Plus />
                                Add charge item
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
            <ChargeItemTable
                items={items}
                currency={currency}
                currencyDecimals={currencyDecimals}
                editable={editable}
                onEdit={(item) => setDialog({ mode: 'edit', item })}
                onArchive={(item) => setDialog({ mode: 'archive', item })}
                onMove={handleMove}
            />
            {editable && dialog?.mode === 'edit' && (
                <ChargeItemDialog
                    property={propertyCode}
                    item={dialog.item}
                    ageGroups={ageGroups}
                    units={units}
                    categories={categories}
                    taxOptions={taxOptions}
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
                                Archive {dialog.item.name}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                Archiving hides this item from new postings
                                while keeping existing folio history intact. You
                                can re-enable it by editing it later.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={archiving}>
                                Cancel
                            </AlertDialogCancel>
                            <Button
                                variant="destructive"
                                disabled={archiving}
                                onClick={() => confirmArchive(dialog.item)}
                            >
                                Archive item
                            </Button>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            )}
        </div>
    );
}
