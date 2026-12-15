import { Link, usePage } from '@inertiajs/react';
import { index as bankAccounts } from '@/routes/catalogues/bank-accounts';
import { index as chargeItems } from '@/routes/catalogues/charge-items';
import { index as discounts } from '@/routes/catalogues/discounts';
import { index as paymentMethods } from '@/routes/catalogues/payment-methods';
import { index as roomRevenue } from '@/routes/catalogues/room-revenue';
import { index as taxes } from '@/routes/catalogues/taxes';
import { index as transactionCodes } from '@/routes/catalogues/transaction-codes';
import { cn } from '@/lib/utils';

export function CatalogueNav() {
    const { url, props } = usePage();
    const property = props.currentProperty;

    if (!property) {
        return null;
    }

    const pathname = url.split('?')[0];
    const code = property.code;
    const roomRevenueHref = roomRevenue.url(code);

    const tabs = [
        { label: 'Taxes', href: taxes.url(code), support: true },
        { label: 'Charge items', href: chargeItems.url(code), support: true },
        { label: 'Discounts', href: discounts.url(code), support: true },
        { label: 'Payment methods', href: paymentMethods.url(code) },
        { label: 'Bank accounts', href: bankAccounts.url(code) },
        { label: 'Transaction codes', href: transactionCodes.url(code) },
        {
            label: 'Room revenue',
            href: roomRevenueHref,
            matchPrefix: true,
        },
    ].filter((tab) => !props.supportAccess || tab.support);

    return (
        <nav aria-label="Catalogues" className="overflow-x-auto border-b">
            <ul className="flex min-w-max items-center gap-1">
                {tabs.map((tab) => {
                    const active = tab.matchPrefix
                        ? pathname === tab.href ||
                          pathname.startsWith(`${tab.href}/`)
                        : pathname === tab.href;

                    return (
                        <li key={tab.href}>
                            <Link
                                href={tab.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex items-center border-b-2 px-3 py-2 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                    active
                                        ? 'border-primary text-foreground'
                                        : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground',
                                )}
                            >
                                {tab.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
