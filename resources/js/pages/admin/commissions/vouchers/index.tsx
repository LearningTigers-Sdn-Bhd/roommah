import { Head, Link, router } from '@inertiajs/react';
import { FileCheck } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/app/data-table';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { CommissionsHeader } from '@/features/admin/commissions-header';
import { Figure } from '@/features/admin/figure';
import { index, show } from '@/routes/admin/commissions/vouchers';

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
    vouchers: RowsPagination & { data: VoucherRow[] };
    totals: { currency: string; status: string; amount: string }[];
};

const statusTone = (status: string) =>
    status === 'paid'
        ? 'success'
        : status === 'approved'
          ? 'neutral'
          : 'warning';

const columns: ColumnDef<VoucherRow>[] = [
    {
        accessorKey: 'number',
        header: 'Voucher',
        cell: ({ row }) => (
            <Link
                href={show(row.original.id)}
                className="font-medium text-primary hover:underline"
            >
                {row.original.number}
            </Link>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <StatusBadge tone={statusTone(row.original.status)}>
                <span className="capitalize">{row.original.status}</span>
            </StatusBadge>
        ),
    },
    {
        accessorKey: 'period_start',
        header: 'Period',
        cell: ({ row }) => (
            <>
                <DateText value={row.original.period_start} /> →{' '}
                <DateText value={row.original.period_end} />
            </>
        ),
    },
    {
        accessorKey: 'due_on',
        header: 'Due on',
        cell: ({ row }) => <DateText value={row.original.due_on} />,
    },
    {
        accessorKey: 'paid_on',
        header: 'Paid on',
        cell: ({ row }) =>
            row.original.paid_on ? (
                <DateText value={row.original.paid_on} />
            ) : (
                <span className="text-muted-foreground">—</span>
            ),
    },
    {
        accessorKey: 'amount',
        header: () => <span className="block text-right">Amount</span>,
        cell: ({ row }) => (
            <span className="block text-right font-medium tabular-nums">
                <MoneyText
                    amount={row.original.amount}
                    currency={row.original.currency}
                    decimals={2}
                />
            </span>
        ),
    },
];

export default function AdminVouchersIndex({ vouchers, totals }: Props) {
    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Payout vouchers" />
            <CommissionsHeader active="vouchers" />
            {totals.length > 0 && (
                <dl className="flex flex-wrap gap-x-10 gap-y-3 rounded-xl border px-4 py-3">
                    {totals.map((t) => (
                        <Figure
                            key={`${t.currency}-${t.status}`}
                            label={
                                <span className="capitalize">
                                    {t.status} ({t.currency})
                                </span>
                            }
                        >
                            <MoneyText
                                amount={t.amount}
                                currency={t.currency}
                                decimals={2}
                            />
                        </Figure>
                    ))}
                </dl>
            )}
            <DataTable
                label="Payout vouchers"
                columns={columns}
                data={vouchers.data}
                getRowId={(row) => String(row.id)}
                server={{
                    route: ({ mergeQuery }) =>
                        index({
                            query: {
                                ...sizeQuery(vouchers.per_page),
                                ...mergeQuery,
                            },
                        }),
                    pagination: vouchers,
                    paginationSummary: vouchers.total > 0 && (
                        <RowsSummary
                            pagination={vouchers}
                            noun={['voucher', 'vouchers']}
                            onSizeChange={(per_page) =>
                                router.get(
                                    index.url({ query: { per_page } }),
                                    {},
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        icon={FileCheck}
                        title="No payout vouchers yet"
                        description="Payout vouchers are generated at the end of each commission cycle."
                    />
                }
            />
        </div>
    );
}
