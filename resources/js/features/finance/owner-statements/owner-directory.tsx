import { SelectBox } from '@/components/app/select-box';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Records } from '@/components/app/records';
import { PropertyMoney } from '@/components/app/property-money';
import { StatusBadge } from '@/components/app/status-badge';
import type { Directory } from '@/features/finance/owner-statements/types';
import { options, type Option } from '@/lib/options';
import { show, forecast } from '@/routes/finance/owner-statements';
export function OwnerDirectory({
    page,
    property,
    statuses,
}: {
    page: Directory;
    property: string;
    statuses: Option[];
}) {
    const [status, setStatus] = useState('');
    const labels = options(statuses);
    return (
        <>
            <label className="text-sm">
                Status{' '}
                <SelectBox
                    className="rounded border bg-background p-2"
                    value={status}
                    onChange={(e) => setStatus(e.target.value)}
                >
                    <option value="">All statements</option>
                    {statuses.map((s) => (
                        <option key={s.value} value={s.value}>
                            {s.label}
                        </option>
                    ))}
                </SelectBox>
            </label>
            <Records
                title="Owner statements"
                rows={
                    status
                        ? page.rows.filter((r) => r.status === status)
                        : page.rows
                }
                empty="Choose another month or check the unit ownership dates."
                identify={(r) => r.unitOwnerId}
                columns={{
                    Owner: (r) => (
                        <Link
                            className="underline"
                            href={show([property, r.unitOwnerId, page.month])}
                        >
                            {r.ownerName}
                        </Link>
                    ),
                    Units: (r) => r.units.join(', '),
                    Revenue: (r) => <PropertyMoney amount={r.revenue} />,
                    Costs: (r) => <PropertyMoney amount={r.costs} />,
                    'Owner amount': (r) => (
                        <PropertyMoney amount={r.ownerAmount} />
                    ),
                    Operator: (r) => (
                        <PropertyMoney amount={r.operatorAmount} />
                    ),
                    Status: (r) => (
                        <StatusBadge
                            tone={
                                r.status === 'out_of_date'
                                    ? 'warning'
                                    : 'neutral'
                            }
                        >
                            {labels[r.status]}{' '}
                            {r.revision && ' · r' + r.revision}
                        </StatusBadge>
                    ),
                    Payment: (r) =>
                        r.paymentStatus?.replaceAll('_', ' ') ?? '—',
                    Forecast: (r) => (
                        <Link
                            className="underline"
                            href={forecast([property, r.unitOwnerId])}
                        >
                            Forecast
                        </Link>
                    ),
                }}
            />
        </>
    );
}
