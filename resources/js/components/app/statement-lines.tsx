import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
export type StatementDetails = {
    from: string;
    to: string;
    openingBalance: string;
    closingBalance: string;
    lines: {
        date: string;
        kind: string;
        label: string;
        number: string;
        description: string;
        amount: string;
        balance: string;
    }[];
};
export function StatementLines({ lines }: Pick<StatementDetails, 'lines'>) {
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
