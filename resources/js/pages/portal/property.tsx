import { Head, Link, usePage } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { statements } from '@/routes/portal';
import { create, index as bookingsIndex } from '@/routes/portal/bookings';

type Props = {
    company: {
        id: number;
        name: string;
        status: string;
        status_label: string;
        cancel_cutoff_days: number;
    };
    summary: {
        balance: string;
        overdue: string;
        credit: string;
        open_count: number;
    };
    canBook: boolean;
    businessDate: string;
};

export default function PortalProperty({
    company,
    summary,
    canBook,
    businessDate,
}: Props) {
    const { currentProperty, propertyCurrency } = usePage().props;
    const propertyCode = currentProperty?.code ?? '';
    const currency = propertyCurrency ?? 'MYR';

    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`${currentProperty?.name ?? 'Property'} · Portal`} />
            <PageHeader
                title={currentProperty?.name ?? company.name}
                description={`${company.name} · Business date ${businessDate}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge
                            tone={
                                company.status === 'active'
                                    ? 'success'
                                    : 'warning'
                            }
                        >
                            {company.status_label}
                        </StatusBadge>
                        {canBook && propertyCode && (
                            <Button asChild size="sm">
                                <Link href={create(propertyCode)}>
                                    New booking
                                </Link>
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Open balance</p>
                    <p className="mt-1 text-xl font-semibold">
                        <MoneyText
                            amount={summary.balance}
                            currency={currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Overdue</p>
                    <p className="mt-1 text-xl font-semibold">
                        <MoneyText
                            amount={summary.overdue}
                            currency={currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Available credit</p>
                    <p className="mt-1 text-xl font-semibold">
                        <MoneyText
                            amount={summary.credit}
                            currency={currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Open invoices</p>
                    <p className="mt-1 text-xl font-semibold tabular-nums">
                        {summary.open_count}
                    </p>
                </div>
            </div>

            <section className="grid gap-3 rounded-xl border p-5 text-sm">
                <h2 className="font-semibold">Account terms & shortcuts</h2>
                <p className="text-muted-foreground">
                    Free cancellation cutoff: {company.cancel_cutoff_days}{' '}
                    {company.cancel_cutoff_days === 1 ? 'day' : 'days'} before
                    arrival · As of <DateText value={businessDate} />.
                </p>
                {propertyCode && (
                    <div className="flex flex-wrap gap-2 pt-1">
                        <Button asChild variant="outline">
                            <Link href={bookingsIndex(propertyCode)}>
                                View bookings
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={statements(propertyCode)}>
                                Statements, invoices & slips
                            </Link>
                        </Button>
                    </div>
                )}
            </section>
        </main>
    );
}
