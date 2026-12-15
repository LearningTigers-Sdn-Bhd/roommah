import { Records } from '@/components/app/records';
import { PropertyMoney } from '@/components/app/property-money';
import type { Detail } from '@/features/finance/payouts/types';
export function VoucherTotals({ totals }: { totals: Detail['totals'] }) {
    return (
        <Records
            title="Voucher totals"
            rows={totals}
            columns={{
                Type: (r) => r.type.replaceAll('_', ' '),
                Service: (r) => r.service?.replaceAll('_', ' ') ?? '—',
                Amount: (r) => <PropertyMoney amount={r.amount} />,
            }}
        />
    );
}
