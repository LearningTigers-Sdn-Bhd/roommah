import { usePage } from '@inertiajs/react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { aging, paymentsDue } from '@/routes/finance/city-ledger';
import { index as requests } from '@/routes/finance/city-ledger/cancellation-requests';
import { index as companies } from '@/routes/finance/city-ledger/companies';
import { index as invoices } from '@/routes/finance/city-ledger/invoices';

export function LedgerTabs() {
    const code = usePage().props.currentProperty!.code;
    const { isCurrentUrl } = useCurrentUrl();
    return (
        <OfficeTabs
            label="City ledger"
            items={[
                { label: 'Companies', href: companies.url(code) },
                { label: 'Invoices', href: invoices.url(code) },
                { label: 'Aging', href: aging.url(code) },
                { label: 'Payments due', href: paymentsDue.url(code) },
                { label: 'Cancellation requests', href: requests.url(code) },
            ].map((item) => ({ ...item, active: isCurrentUrl(item.href) }))}
        />
    );
}
