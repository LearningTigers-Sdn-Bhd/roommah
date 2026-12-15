import { Head } from '@inertiajs/react';
import {
    preview as previewAction,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/RoomRevenueController';
import { CatalogueNav } from '@/components/app/catalogue-nav';
import { PageHeader } from '@/components/app/page-header';
import { RoomRevenueNav } from '@/features/catalogues/room-revenue-nav';
import { RoomRevenueTaxForm } from '@/features/catalogues/room-revenue-tax-form';
import type {
    RoomRevenuePreview,
    TaxOption,
} from '@/features/catalogues/types';
import { useSetupAccess } from '@/hooks/use-setup-access';

type Props = {
    taxes: TaxOption[];
    taxIds: number[];
    preview: RoomRevenuePreview;
    currency: string;
    currencyDecimals: number;
};

export default function RoomRevenueIndex({
    taxes,
    taxIds,
    preview,
    currency,
    currencyDecimals,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Room revenue" />
            <CatalogueNav />
            <PageHeader
                title="Room revenue"
                description="Choose which taxes apply to room nights and manage stay policies."
            />
            <RoomRevenueNav />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <RoomRevenueTaxForm
                taxes={taxes}
                taxIds={taxIds}
                initialPreview={preview}
                currency={currency}
                currencyDecimals={currencyDecimals}
                editable={editable}
                previewRoute={previewAction(propertyCode)}
                updateRoute={update(propertyCode)}
            />
        </div>
    );
}
