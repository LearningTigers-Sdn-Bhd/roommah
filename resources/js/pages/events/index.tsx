import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { Pick, choices, type Choice } from '@/components/app/pick';
import { Head, Link, usePage, useForm } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { PageLinks, type Pagination } from '@/components/app/page-links';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import api from '@/routes/events';
type Row = {
    id: number;
    number: string;
    name: string;
    payerName: string;
    startsOn: string;
    endsOn: string;
    statusLabel: string;
    balance: string;
};
type Props = {
    events: { data: Row[]; meta: Pagination };
    filters: { search: string; status: string; period: string };
    periods: Choice[];
    statuses: Choice[];
    canManage: boolean;
    currency: string;
};
export default function Index({
    events,
    filters,
    periods,
    statuses,
    canManage,
    currency,
}: Props) {
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const code = currentProperty!.code;
    const f = useForm({ filter: filters });
    return (
        <div className="mx-auto grid w-full max-w-6xl gap-4 p-4 sm:p-8">
            <Head title="Events" />
            <PageHeader
                title="Events"
                actions={
                    canManage && !supportAccess ? (
                        <Button asChild>
                            <Link href={api.create(code)}>New event</Link>
                        </Button>
                    ) : undefined
                }
            />
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    f.submit(api.index(code));
                }}
            >
                <label>
                    Search
                    <Input
                        placeholder="Name, number or payer"
                        value={f.data.filter.search}
                        onChange={(e) =>
                            f.setData('filter.search', e.target.value)
                        }
                    />
                </label>
                <Pick
                    label="Period"
                    value={f.data.filter.period}
                    options={choices(periods)}
                    onChange={(v) => f.setData('filter.period', v)}
                />
                <Pick
                    label="Status"
                    optional
                    value={f.data.filter.status}
                    options={choices(statuses)}
                    onChange={(v) => f.setData('filter.status', v)}
                />
                <Button disabled={f.processing}>Filter</Button>
            </form>
            {!events.data.length && 'No events match these filters.'}
            {events.data.map((r) => (
                <Link
                    className="grid gap-2 rounded-xl border bg-card p-4 hover:bg-muted sm:grid-cols-2"
                    href={api.show([code, r.id])}
                    key={r.id}
                >
                    <strong>
                        {r.number} · {r.name}
                    </strong>
                    <span>
                        <DateText value={r.startsOn} /> –{' '}
                        <DateText value={r.endsOn} />
                    </span>
                    <span>
                        {r.payerName} · {r.statusLabel}
                    </span>
                    <span>
                        Balance{' '}
                        <MoneyText
                            amount={r.balance}
                            currency={currency}
                            decimals={currencyDecimals ?? 2}
                        />
                    </span>
                </Link>
            ))}
            <PageLinks
                pagination={events.meta}
                href={(page) =>
                    api.index.url(code, { query: { filter: filters, page } })
                }
            />
        </div>
    );
}
