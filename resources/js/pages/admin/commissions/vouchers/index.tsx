import { Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { show } from '@/routes/admin/commissions/vouchers';

type VoucherRow = {
    id: number;
    property_id: number;
    number: string;
    period_start: string;
    period_end: string;
    due_on: string;
    status: string;
    paid_on: string | null;
    currency: string;
    amount: string;
};

type Props = {
    vouchers: {
        data: VoucherRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    totals: { currency: string; status: string; amount: string }[];
};

const statusTone = (status: string) =>
    status === 'paid'
        ? 'success'
        : status === 'approved'
          ? 'neutral'
          : 'warning';

export default function AdminVouchersIndex({ vouchers, totals }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Payout vouchers" />
            <PageHeader
                title="Payout vouchers"
                description="Review, approve, adjust and record payment for property payout vouchers."
            />

            {totals.length > 0 && (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {totals.map((t) => (
                        <div
                            key={`${t.currency}-${t.status}`}
                            className="rounded-xl border p-4 text-sm"
                        >
                            <p className="text-xs text-muted-foreground capitalize">
                                {t.currency} · {t.status}
                            </p>
                            <p className="mt-1 text-xl font-semibold">
                                <MoneyText
                                    amount={t.amount}
                                    currency={t.currency}
                                    decimals={2}
                                />
                            </p>
                        </div>
                    ))}
                </div>
            )}

            {!vouchers.data.length ? (
                <EmptyState
                    title="No payout vouchers yet"
                    description="Payout vouchers are generated at the end of each commission cycle."
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Voucher</th>
                                <th className="px-4 py-3">Period</th>
                                <th className="px-4 py-3">Due on</th>
                                <th className="px-4 py-3">Amount</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Paid on</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {vouchers.data.map((v) => (
                                <tr key={v.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-mono text-xs">
                                        <Link
                                            href={show(v.id)}
                                            className="font-semibold underline"
                                        >
                                            {v.number}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 text-xs">
                                        <DateText value={v.period_start} /> →{' '}
                                        <DateText value={v.period_end} />
                                    </td>
                                    <td className="px-4 py-3">
                                        <DateText value={v.due_on} />
                                    </td>
                                    <td className="px-4 py-3 font-medium">
                                        <MoneyText
                                            amount={v.amount}
                                            currency={v.currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge
                                            tone={statusTone(v.status)}
                                        >
                                            {v.status}
                                        </StatusBadge>
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {v.paid_on ? (
                                            <DateText value={v.paid_on} />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <nav
                aria-label="Vouchers pagination"
                className="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                {vouchers.prev_page_url ? (
                    <Link className="underline" href={vouchers.prev_page_url}>
                        Previous
                    </Link>
                ) : (
                    <span />
                )}
                <span className="text-muted-foreground">
                    Page {vouchers.current_page} of {vouchers.last_page} ·{' '}
                    {vouchers.total} vouchers
                </span>
                {vouchers.next_page_url ? (
                    <Link className="underline" href={vouchers.next_page_url}>
                        Next
                    </Link>
                ) : (
                    <span />
                )}
            </nav>
        </main>
    );
}
