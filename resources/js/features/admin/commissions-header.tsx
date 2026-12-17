import { FileCheck, ReceiptText } from 'lucide-react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { index as bookings } from '@/routes/admin/commissions';
import { index as vouchers } from '@/routes/admin/commissions/vouchers';

export function CommissionsHeader({
    active,
}: {
    active: 'bookings' | 'vouchers';
}) {
    return (
        <>
            <header>
                <h1 className="text-[22px] font-semibold tracking-tight">
                    Commissions
                </h1>
                <p className="text-[13px] text-muted-foreground">
                    {active === 'bookings'
                        ? 'What bookings earn and what is still to be paid, by currency.'
                        : 'Approve property payouts and record their payment.'}
                </p>
            </header>
            <OfficeTabs
                label="Commission views"
                variant="segmented"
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
                ]}
            />
        </>
    );
}
