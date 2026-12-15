import { Link } from '@inertiajs/react';
import { Records } from '@/components/app/records';
import { PropertyMoney } from '@/components/app/property-money';
import { StatusBadge } from '@/components/app/status-badge';
import type { CompanyRow } from '@/features/city-ledger/company-types';
import { show } from '@/routes/finance/city-ledger/companies';
export function CompanyDirectory({
    rows,
    property,
}: {
    rows: CompanyRow[];
    property: string;
}) {
    return (
        <Records
            title="Companies"
            rows={rows}
            empty="Clear the filters or add a company to start a new account."
            identify={(r) => r.id}
            columns={{
                Company: (r) => (
                    <Link className="underline" href={show([property, r.id])}>
                        {r.name}
                    </Link>
                ),
                Type: (r) => r.typeLabel,
                Market: (r) => r.marketLabel,
                'Direct bill': (r) => (r.directBillEnabled ? 'Yes' : 'No'),
                Limit: (r) =>
                    r.creditLimit ? (
                        <PropertyMoney amount={r.creditLimit} />
                    ) : (
                        'No limit'
                    ),
                'Terms (days)': (r) => r.paymentTermsDays ?? 'Default',
                Status: (r) => (
                    <div className="flex gap-2">
                        <StatusBadge
                            tone={r.status === 'active' ? 'success' : 'warning'}
                        >
                            {r.statusLabel}
                        </StatusBadge>
                        {r.overLimit && (
                            <StatusBadge tone="danger">Over limit</StatusBadge>
                        )}
                    </div>
                ),
            }}
        />
    );
}
