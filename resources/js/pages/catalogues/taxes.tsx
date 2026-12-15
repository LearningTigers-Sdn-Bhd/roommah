import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Can } from '@/components/app/can';
import type { EnumOption } from '@/components/app/enum-select';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { ArchiveTaxDialog } from '@/features/catalogues/archive-tax-dialog';
import { TaxForm } from '@/features/catalogues/tax-form';
import { TaxTable } from '@/features/catalogues/tax-table';
import { usePermissions } from '@/hooks/use-permissions';

type Tax = App.Data.Catalogues.TaxData;
export type TaxPageProps = {
    taxes: Tax[];
    rateTypes: EnumOption<Tax['rate_type']>[];
    currency: string;
    currencyDecimals: number;
};
type Dialog = { mode: 'edit'; tax?: Tax } | { mode: 'archive'; tax: Tax };
const permission = 'settings.manage';
export default function Taxes({
    taxes,
    rateTypes,
    currency,
    currencyDecimals,
}: TaxPageProps) {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const close = () => setDialog(null);
    const locked = currentProperty?.status === 'pending_approval';
    const editable =
        !!currentProperty && !locked && !supportAccess && can(permission);
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Taxes" />
            <PageHeader
                title="Taxes"
                description="Manage tax rates and collection rules for this property."
                actions={
                    currentProperty &&
                    !supportAccess &&
                    !locked && (
                        <Can permission={permission}>
                            <Button onClick={() => setDialog({ mode: 'edit' })}>
                                <Plus />
                                Create tax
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
            <div className="min-w-0">
                <TaxTable
                    taxes={taxes}
                    currency={currency}
                    currencyDecimals={currencyDecimals}
                    editable={editable}
                    onEdit={(tax) => setDialog({ mode: 'edit', tax })}
                    onArchive={(tax) => setDialog({ mode: 'archive', tax })}
                />
            </div>
            {editable &&
                dialog &&
                (dialog.mode === 'archive' ? (
                    <ArchiveTaxDialog
                        property={currentProperty.code}
                        tax={dialog.tax}
                        currencyDecimals={currencyDecimals}
                        onClose={close}
                    />
                ) : (
                    <TaxForm
                        property={currentProperty.code}
                        tax={dialog.tax}
                        rateTypes={rateTypes}
                        currency={currency}
                        currencyDecimals={currencyDecimals}
                        onClose={close}
                    />
                ))}
        </div>
    );
}
