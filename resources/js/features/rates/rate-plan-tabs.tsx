import { Link, usePage } from '@inertiajs/react';
import { savedPrices } from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { edit as editChildPrices } from '@/actions/App/Http/Controllers/Rates/RatePlanChildPriceController';
import { show as showCompanies } from '@/actions/App/Http/Controllers/Rates/RatePlanCompanyController';
import { edit as editPlan } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { edit as editPricing } from '@/actions/App/Http/Controllers/Rates/RatePlanPricingController';
import { edit as editRoomTypes } from '@/actions/App/Http/Controllers/Rates/RatePlanRoomTypeController';
import { edit as editDiscounts } from '@/actions/App/Http/Controllers/Rates/RatePlanStayDiscountController';
import { cn } from '@/lib/utils';

export function RatePlanTabs({
    property,
    ratePlanId,
    usesChildPrices = true,
    isDayUse = false,
}: {
    property: string;
    ratePlanId: number;
    usesChildPrices?: boolean;
    isDayUse?: boolean;
}) {
    const pathname = usePage().url.split('?')[0];
    const params = { property, ratePlan: ratePlanId };

    const tabs = [
        { label: 'Details', href: editPlan.url(params) },
        { label: 'Room types', href: editRoomTypes.url(params) },
        { label: 'Pricing', href: editPricing.url(params) },
        ...(usesChildPrices
            ? [{ label: 'Child prices', href: editChildPrices.url(params) }]
            : []),
        ...(!isDayUse
            ? [{ label: 'Discounts', href: editDiscounts.url(params) }]
            : []),
        { label: 'Companies', href: showCompanies.url(params) },
        { label: 'Saved prices', href: savedPrices.url(params) },
    ];

    return (
        <nav
            aria-label="Rate plan sections"
            className="overflow-x-auto border-b"
        >
            <ul className="flex min-w-max items-center gap-1">
                {tabs.map((tab) => {
                    const active = pathname === tab.href;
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
