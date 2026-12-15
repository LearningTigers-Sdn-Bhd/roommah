import { Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import { StatusBadge } from '@/components/app/status-badge';
import type { Voucher } from '@/features/finance/payouts/types';
import { show } from '@/routes/finance/payouts/vouchers';
export function VoucherList({
    rows,
    property,
}: {
    rows: Voucher[];
    property: string;
}) {
    return (
        <Records
            title="Payment vouchers"
            rows={rows}
            identify={(r) => r.id}
            columns={{
                Voucher: (r) => (
                    <Link className="underline" href={show([property, r.id])}>
                        {r.number}
                    </Link>
                ),
                Period: (r) => (
                    <>
                        <DateText value={r.period_start.slice(0, 10)} /> –{' '}
                        <DateText value={r.period_end.slice(0, 10)} />
                    </>
                ),
                Due: (r) => <DateText value={r.due_on.slice(0, 10)} />,
                Amount: (r) => <PropertyMoney amount={r.amount} />,
                Status: (r) => (
                    <StatusBadge>{r.status.replaceAll('_', ' ')}</StatusBadge>
                ),
                Paid: (r) =>
                    r.paid_on && <DateText value={r.paid_on.slice(0, 10)} />,
            }}
        />
    );
}
