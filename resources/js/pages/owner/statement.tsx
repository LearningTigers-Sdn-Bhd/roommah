import { Head, Link, usePage } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { statements } from '@/routes/owner';
import { pdf } from '@/routes/owner/statements';

type Props = {
    statement: {
        ownerName: string;
        propertyName: string;
        month: string;
        revenueBase: string;
        currency: string;
        revenue: string;
        costs: string;
        net: string;
        ownerAmount: string;
        lines: {
            roomNumber: string;
            roomTypeName: string;
            ownedFrom: string;
            ownedTo: string;
            nights: number;
            revenue: string;
            costs: { name: string; category: string; amount: string }[];
            costsTotal: string;
            net: string;
            sharePercent: string;
            ownerAmount: string;
        }[];
    };
    payment: {
        status: string;
        amount: string | null;
        paidOn: string | null;
        method: string | null;
        reference: string | null;
    };
    revision: number;
};

export default function OwnerStatementShow({
    statement,
    payment,
    revision,
}: Props) {
    const propertyCode = usePage().props.currentProperty?.code ?? '';

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Statement ${statement.month}`} />
            {propertyCode && (
                <div className="text-sm">
                    <Link href={statements(propertyCode)} className="underline">
                        Issued statements
                    </Link>
                </div>
            )}
            <PageHeader
                title={`Statement · ${statement.month}`}
                description={`${statement.propertyName} · ${statement.ownerName} · Revision ${revision}`}
                actions={
                    <div className="flex items-center gap-2">
                        <StatusBadge
                            tone={
                                payment.status === 'paid'
                                    ? 'success'
                                    : 'warning'
                            }
                        >
                            {payment.status.replaceAll('_', ' ')}
                        </StatusBadge>
                        {propertyCode && (
                            <Button asChild size="sm">
                                <a
                                    href={pdf.url({
                                        property: propertyCode,
                                        month: statement.month,
                                    })}
                                >
                                    Download PDF
                                </a>
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Revenue</p>
                    <p className="mt-1 text-xl font-semibold">
                        <MoneyText
                            amount={statement.revenue}
                            currency={statement.currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Costs</p>
                    <p className="mt-1 text-xl font-semibold">
                        <MoneyText
                            amount={statement.costs}
                            currency={statement.currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Net</p>
                    <p className="mt-1 text-xl font-semibold">
                        <MoneyText
                            amount={statement.net}
                            currency={statement.currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border bg-muted/30 p-4 text-sm">
                    <p className="text-muted-foreground">Owner amount</p>
                    <p className="mt-1 text-xl font-semibold">
                        <MoneyText
                            amount={statement.ownerAmount}
                            currency={statement.currency}
                            decimals={2}
                        />
                    </p>
                </div>
            </div>

            {payment.paidOn && (
                <section className="grid gap-1 rounded-xl border p-4 text-sm">
                    <p className="font-medium">Payment details</p>
                    <p className="text-muted-foreground">
                        Paid <DateText value={payment.paidOn} />
                        {payment.method
                            ? ` via ${payment.method.replaceAll('_', ' ')}`
                            : ''}
                        {payment.reference
                            ? ` · Ref: ${payment.reference}`
                            : ''}
                    </p>
                </section>
            )}

            <section className="grid gap-4">
                <h2 className="font-semibold">Unit breakdown</h2>
                {statement.lines.map((line) => (
                    <div
                        key={`${line.roomNumber}-${line.ownedFrom}`}
                        className="grid gap-3 rounded-xl border p-5 text-sm"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <strong>
                                    Unit {line.roomNumber} · {line.roomTypeName}
                                </strong>
                                <p className="text-xs text-muted-foreground">
                                    Owned <DateText value={line.ownedFrom} /> to{' '}
                                    <DateText value={line.ownedTo} /> ·{' '}
                                    {line.nights} nights · Share{' '}
                                    {line.sharePercent}%
                                </p>
                            </div>
                            <strong className="text-base">
                                <MoneyText
                                    amount={line.ownerAmount}
                                    currency={statement.currency}
                                    decimals={2}
                                />
                            </strong>
                        </div>
                        <dl className="grid grid-cols-3 gap-2 border-t pt-3 text-xs">
                            <div>
                                <dt className="text-muted-foreground">
                                    Revenue
                                </dt>
                                <dd className="font-medium">
                                    <MoneyText
                                        amount={line.revenue}
                                        currency={statement.currency}
                                        decimals={2}
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Costs</dt>
                                <dd className="font-medium">
                                    <MoneyText
                                        amount={line.costsTotal}
                                        currency={statement.currency}
                                        decimals={2}
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Net</dt>
                                <dd className="font-medium">
                                    <MoneyText
                                        amount={line.net}
                                        currency={statement.currency}
                                        decimals={2}
                                    />
                                </dd>
                            </div>
                        </dl>
                        {line.costs.length > 0 && (
                            <ul className="divide-y rounded-lg border text-xs">
                                {line.costs.map((cost, idx) => (
                                    <li
                                        key={`${cost.name}-${idx}`}
                                        className="flex justify-between gap-2 px-3 py-2"
                                    >
                                        <span>
                                            {cost.name}{' '}
                                            <span className="text-muted-foreground">
                                                ({cost.category})
                                            </span>
                                        </span>
                                        <MoneyText
                                            amount={cost.amount}
                                            currency={statement.currency}
                                            decimals={2}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                ))}
            </section>
        </div>
    );
}
