import { Link, usePage } from '@inertiajs/react';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import type { AgingRow } from '@/features/city-ledger/payment-types';
import { statement } from '@/routes/finance/city-ledger/companies';
export function AgingTable({ rows, asAt }: { rows: AgingRow[]; asAt: string }) {
    const property = usePage().props.currentProperty!.code;
    return (
        <Records
            title="Aging balances"
            rows={rows}
            identify={(r) => r.companyId ?? 'totals'}
            columns={{
                Company: (r) =>
                    r.companyId ? (
                        <Link
                            className="underline"
                            href={statement([property, r.companyId], {
                                query: { to: asAt },
                            })}
                        >
                            {r.companyName}
                        </Link>
                    ) : (
                        <strong>{r.companyName}</strong>
                    ),
                Current: (r) => <PropertyMoney amount={r.current} />,
                '1–30 days': (r) => <PropertyMoney amount={r.days1to30} />,
                '31–60 days': (r) => <PropertyMoney amount={r.days31to60} />,
                '61–90 days': (r) => <PropertyMoney amount={r.days61to90} />,
                'Over 90 days': (r) => <PropertyMoney amount={r.over90} />,
                Credit: (r) => <PropertyMoney amount={r.credit} />,
                Total: (r) => <PropertyMoney amount={r.total} />,
            }}
        />
    );
}
