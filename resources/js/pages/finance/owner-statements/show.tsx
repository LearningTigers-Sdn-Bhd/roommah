import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { RecordDetails } from '@/components/app/record-details';
import { PropertyMoney } from '@/components/app/property-money';
import { StatusBadge } from '@/components/app/status-badge';
import { StatementActions } from '@/features/finance/owner-statements/statement-actions';
import { StatementHistory } from '@/features/finance/owner-statements/statement-history';
import type { StatementProps } from '@/features/finance/owner-statements/types';
import { index, forecast, show } from '@/routes/finance/owner-statements';
export default function Show(props: StatementProps) {
    const { detail: d, bank } = props;
    const s = d.statement;
    const property = usePage().props.currentProperty!.code;
    const href = index(property, { query: { month: s.month } });
    return (
        <OfficePage
            title={s.ownerName + ' · ' + s.month}
            description={
                s.propertyName + ' · ' + s.revenueBase.replaceAll('_', ' ')
            }
            parent={{ title: 'Owner statements', href }}
            actions={<StatementActions {...props} />}
        >
            <div className="flex flex-wrap items-center gap-4 text-sm">
                <Link className="underline" href={href}>
                    All statements
                </Link>
                <Link
                    className="underline"
                    href={show([property, d.ownerId, s.month])}
                >
                    Current
                </Link>
                <Link
                    className="underline"
                    href={forecast([property, d.ownerId])}
                >
                    Forecast
                </Link>
                <StatusBadge>
                    {d.isDraft
                        ? 'Draft · ' + d.status.replaceAll('_', ' ')
                        : 'Revision ' +
                          d.selectedRevision +
                          ' · ' +
                          d.revisions.find(
                              (r) => r.revision === d.selectedRevision,
                          )?.status}
                </StatusBadge>
            </div>
            <RecordDetails
                items={{
                    Revenue: <PropertyMoney amount={s.revenue} />,
                    Costs: <PropertyMoney amount={s.costs} />,
                    Net: <PropertyMoney amount={s.net} />,
                    [s.ownerAmount.startsWith('-')
                        ? 'Due from owner'
                        : 'Owner amount']: (
                        <PropertyMoney amount={s.ownerAmount} />
                    ),
                    Operator: <PropertyMoney amount={d.operatorAmount} />,
                    Bank: bank
                        ? [
                              bank.bankName,
                              bank.accountName,
                              bank.accountNumberMasked,
                          ].join(' · ')
                        : 'Not set',
                }}
            />
            {d.differences && (
                <section className="grid gap-2">
                    <h2 className="font-semibold">
                        Out of date · changes since issue
                    </h2>
                    <RecordDetails
                        items={{
                            Revenue: (
                                <PropertyMoney amount={d.differences.revenue} />
                            ),
                            Costs: (
                                <PropertyMoney amount={d.differences.costs} />
                            ),
                            Owner: (
                                <PropertyMoney
                                    amount={d.differences.ownerAmount}
                                />
                            ),
                        }}
                    />
                </section>
            )}
            <StatementHistory detail={d} property={property} />
        </OfficePage>
    );
}
