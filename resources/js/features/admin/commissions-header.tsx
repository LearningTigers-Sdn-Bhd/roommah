import type { ReactNode } from 'react';
import { FileCheck, Percent, ReceiptText } from 'lucide-react';
import { SectionTabs } from '@/components/app/section-tabs';
import { index as bookings, rates } from '@/routes/admin/commissions';
import { index as vouchers } from '@/routes/admin/commissions/vouchers';

const descriptions = {
    bookings: 'What bookings earn and what is still to be paid, by currency.',
    vouchers: 'Approve property payouts and record their payment.',
    rates: 'The platform percentage for each service, from a chosen date.',
};

export function CommissionsHeader({
    active,
    action,
}: {
    active: keyof typeof descriptions;
    action?: ReactNode;
}) {
    return (
        <>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        Commissions
                    </h1>
                    <p className="text-[13px] text-muted-foreground">
                        {descriptions[active]}
                    </p>
                </div>
                {action}
            </header>
            <SectionTabs
                label="Commission views"
                items={[
                    {
                        label: 'Bookings',
                        icon: ReceiptText,
                        href: bookings(),
                        active: active === 'bookings',
                    },
                    {
                        label: 'Payout vouchers',
                        icon: FileCheck,
                        href: vouchers(),
                        active: active === 'vouchers',
                    },
                    {
                        label: 'Rates',
                        icon: Percent,
                        href: rates(),
                        active: active === 'rates',
                    },
                ]}
            />
        </>
    );
}
