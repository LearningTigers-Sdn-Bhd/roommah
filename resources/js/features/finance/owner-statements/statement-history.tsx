import { Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { Records } from '@/components/app/records';
import { PropertyMoney } from '@/components/app/property-money';
import type { Detail } from '@/features/finance/owner-statements/types';
import { show } from '@/routes/finance/owner-statements';
export function StatementHistory({
    detail: d,
    property,
}: {
    detail: Detail;
    property: string;
}) {
    return (
        <>
            <h2 className="font-semibold">Revenue and costs by unit</h2>
            <Records
                title="Statement lines"
                rows={d.statement.lines}
                columns={{
                    Unit: (r) => r.roomNumber + ' · ' + r.roomTypeName,
                    Ownership: (r) => (
                        <>
                            <DateText value={r.ownedFrom} /> –{' '}
                            <DateText value={r.ownedTo} />
                        </>
                    ),
                    Nights: (r) => r.nights,
                    Revenue: (r) => <PropertyMoney amount={r.revenue} />,
                    Costs: (r) => (
                        <>
                            <PropertyMoney amount={r.costsTotal} />
                            {r.costs.map((c, i) => (
                                <p key={i}>
                                    {c.category} · {c.name}{' '}
                                    <PropertyMoney amount={c.amount} />
                                </p>
                            ))}
                        </>
                    ),
                    Net: (r) => <PropertyMoney amount={r.net} />,
                    Share: (r) => r.sharePercent + '%',
                    Owner: (r) => <PropertyMoney amount={r.ownerAmount} />,
                }}
            />
            <h2 className="font-semibold">Revisions</h2>
            <Records
                title="Revisions"
                rows={d.revisions}
                identify={(r) => r.revision}
                columns={{
                    Revision: (r) => (
                        <Link
                            className="underline"
                            href={show(
                                [property, d.ownerId, d.statement.month],
                                { query: { revision: r.revision } },
                            )}
                        >
                            Revision {r.revision}
                        </Link>
                    ),
                    Status: (r) => r.status,
                    Issued: (r) => <DateText value={r.issuedAt} />,
                    'Issued by': (r) => r.issuedBy,
                    Voided: (r) =>
                        r.voidedAt && <DateText value={r.voidedAt} />,
                    Reason: (r) => r.voidReason,
                }}
            />
            <h2 className="font-semibold">Month payment history</h2>
            <Records
                title="Payments"
                rows={d.payments}
                columns={{
                    Recorded: (r) => <DateText value={r.recordedAt} />,
                    Status: (r) => r.status.replaceAll('_', ' '),
                    Amount: (r) => <PropertyMoney amount={r.amount} />,
                    Paid: (r) => r.paidOn && <DateText value={r.paidOn} />,
                    Method: (r) => r.method,
                    Bank: (r) => [r.bankName, r.accountNumberMasked].join(' '),
                    Reference: (r) => r.reference,
                    Note: (r) => r.note,
                }}
            />
        </>
    );
}
