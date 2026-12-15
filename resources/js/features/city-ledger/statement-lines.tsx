import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import type { Statement } from '@/features/city-ledger/payment-types';
export function StatementLines({ lines }: Pick<Statement, 'lines'>) {
    return (
        <Records
            title="Statement entries"
            empty="No movements in this date range."
            rows={lines}
            columns={{
                Date: (r) => <DateText value={r.date} />,
                Type: (r) => r.label,
                Number: (r) => r.number,
                Description: (r) => r.description,
                Amount: (r) => <PropertyMoney amount={r.amount} />,
                Balance: (r) => <PropertyMoney amount={r.balance} />,
            }}
        />
    );
}
