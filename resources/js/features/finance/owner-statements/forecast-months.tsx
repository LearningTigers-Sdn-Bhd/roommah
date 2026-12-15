import { Records } from '@/components/app/records';
import { PropertyMoney } from '@/components/app/property-money';
import type { Month } from '@/features/finance/owner-statements/types';
export function ForecastMonths({ months }: { months: Month[] }) {
    return (
        <Records
            title="Forecast months"
            rows={months}
            identify={(r) => r.month}
            columns={{
                Month: (r) => r.month + (r.current ? ' · Current' : ''),
                Nights: (r) => r.nights,
                Revenue: (r) => <PropertyMoney amount={r.revenue} />,
                Costs: (r) => <PropertyMoney amount={r.costs} />,
                Net: (r) => <PropertyMoney amount={r.net} />,
                'Owner amount': (r) => <PropertyMoney amount={r.ownerAmount} />,
            }}
        />
    );
}
