import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { PrintButton } from '@/components/app/print-button';
import { PropertyMoney } from '@/components/app/property-money';
import { DateText } from '@/components/app/date-text';
import { RecordDetails } from '@/components/app/record-details';
import { VoucherTotals } from '@/features/finance/payouts/voucher-totals';
import type { Detail } from '@/features/finance/payouts/types';
import { vouchers } from '@/routes/finance/payouts';
export default function Voucher({ voucher: v }: { voucher: Detail }) {
    const property = usePage().props.currentProperty!;
    const href = vouchers(property.code);
    return (
        <OfficePage
            title={'Voucher ' + v.number}
            description={property.name}
            actions={<PrintButton />}
            parent={{ title: 'Vouchers', href }}
        >
            <Link className="underline print:hidden" href={href}>
                All vouchers
            </Link>
            <RecordDetails
                items={{
                    Period: (
                        <>
                            <DateText value={v.period_start} /> –{' '}
                            <DateText value={v.period_end} />
                        </>
                    ),
                    Due: <DateText value={v.due_on} />,
                    Status: v.status.replaceAll('_', ' '),
                    Amount: <PropertyMoney amount={v.amount} />,
                    Paid: v.paid_on && <DateText value={v.paid_on} />,
                    Reference: v.paid_reference,
                }}
            />
            <VoucherTotals totals={v.totals} />
        </OfficePage>
    );
}
