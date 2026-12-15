import { Head } from '@inertiajs/react';
import { CatalogueNav } from '@/components/app/catalogue-nav';
import { PageHeader } from '@/components/app/page-header';
import { RoomRevenueNav } from '@/features/catalogues/room-revenue-nav';
import { RoomRevenuePolicyForm } from '@/features/catalogues/room-revenue-policy-form';
import type {
    EnumChoice,
    RoomRevenuePolicy,
    RoomRevenuePolicyPreview,
    TaxOption,
} from '@/features/catalogues/types';
import { useSetupAccess } from '@/hooks/use-setup-access';

type Props = {
    tab: string;
    policy: RoomRevenuePolicy;
    roomTaxIds: number[];
    taxes: TaxOption[];
    preview: RoomRevenuePolicyPreview;
    currency: string;
    currencyDecimals: number;
    chargeModes: EnumChoice[];
    rateBases: EnumChoice[];
    scopes: EnumChoice[];
    locales: EnumChoice[];
};

const TAB_TITLES: Record<string, string> = {
    'no-show': 'No-show policy',
    cancellation: 'Cancellation policy',
    'early-departure': 'Early departure policy',
    'late-checkout': 'Late check-out policy',
};

export default function RoomRevenuePolicyPage({
    tab,
    policy,
    roomTaxIds,
    taxes,
    preview,
    currency,
    currencyDecimals,
    chargeModes,
    rateBases,
    scopes,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const title = TAB_TITLES[tab] ?? 'Room revenue policy';

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={title} />
            <CatalogueNav />
            <PageHeader
                title={title}
                description="Configure charge rules, taxes and bilingual guest policy wording."
            />
            <RoomRevenueNav />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <RoomRevenuePolicyForm
                key={tab}
                property={propertyCode}
                tab={tab}
                policy={policy}
                roomTaxIds={roomTaxIds}
                taxes={taxes}
                initialPreview={preview}
                currency={currency}
                currencyDecimals={currencyDecimals}
                chargeModes={chargeModes}
                rateBases={rateBases}
                scopes={scopes}
                editable={editable}
            />
        </div>
    );
}
