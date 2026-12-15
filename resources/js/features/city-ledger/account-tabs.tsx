import { usePage } from '@inertiajs/react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { show, statement } from '@/routes/finance/city-ledger/companies';
import { index } from '@/routes/finance/city-ledger/companies/payments';
export function AccountTabs({ company }: { company: number }) {
    const { props, url } = usePage();
    const args = { property: props.currentProperty!.code, company };
    return (
        <OfficeTabs
            label="Company account"
            items={[
                { label: 'Account', href: show.url(args) },
                { label: 'Payments and proofs', href: index.url(args) },
                { label: 'Statement', href: statement.url(args) },
            ].map((item) => ({
                ...item,
                active: item.href === url.split('?')[0],
            }))}
        />
    );
}
