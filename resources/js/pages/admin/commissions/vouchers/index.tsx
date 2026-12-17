import { Head, Link, router } from '@inertiajs/react';
import {
    CircleCheck,
    FileCheck,
    Hourglass,
    Search,
    SearchX,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { FilterSelect } from '@/components/app/filter-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/app/data-table';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { CommissionsHeader } from '@/features/admin/commissions-header';
import { Stat, StatStrip } from '@/components/app/stat-strip';
import { index, show } from '@/routes/admin/commissions/vouchers';

type VoucherRow = {
    id: number;
    property_id: number;
    property_name: string;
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
    filters: { search: string | null; status: string | null };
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
        accessorKey: 'property_name',
        header: 'Property',
        cell: ({ row }) => (
            <span className="block max-w-56 min-w-32 font-medium wrap-anywhere whitespace-normal">
                {row.original.property_name}
            </span>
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

const statuses = [
    ['draft', 'Draft'],
    ['approved', 'Approved'],
    ['paid', 'Paid'],
    ['carried_forward', 'Carried forward'],
] as const;

export default function AdminVouchersIndex({
    vouchers,
    totals,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const timer = useRef<number | undefined>(undefined);
    const filtered = Boolean(filters.search || filters.status);
    const size = sizeQuery(vouchers.per_page);
    useEffect(() => () => window.clearTimeout(timer.current), []);

    function visit(query: Record<string, string | number | null | undefined>) {
        window.clearTimeout(timer.current);
        router.get(
            index.url({ query }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    function find(value: string) {
        window.clearTimeout(timer.current);
        setSearch(value);
        timer.current = window.setTimeout(
            () => visit({ ...size, ...filters, search: value || null }),
            300,
        );
    }
    function clear() {
        setSearch('');
        visit(size);
    }

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Payout vouchers" />
            <CommissionsHeader active="vouchers" />
            {totals.length > 0 && (
                <StatStrip>
                    {totals.map((t) => (
                        <Stat
                            key={`${t.currency}-${t.status}`}
                            icon={t.status === 'paid' ? CircleCheck : Hourglass}
                            label={
                                <span className="capitalize">
                                    {t.status} vouchers
                                </span>
                            }
                        >
                            <MoneyText
                                amount={t.amount}
                                currency={t.currency}
                                decimals={2}
                            />
                        </Stat>
                    ))}
                </StatStrip>
            )}
            <div
                role="search"
                className="grid gap-2 @xl:grid-cols-[minmax(0,1fr)_13rem]"
            >
                <div className="relative min-w-0">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="search"
                        aria-label="Search vouchers"
                        placeholder="Search by voucher number or property"
                        maxLength={100}
                        className="h-9 rounded-lg pl-9 shadow-none"
                        value={search}
                        onChange={(event) => find(event.target.value)}
                    />
                </div>
                <FilterSelect
                    label="Filter by status"
                    icon={CircleCheck}
                    value={filters.status ?? ''}
                    onChange={(status) =>
                        visit({
                            ...size,
                            search: search || null,
                            status: status || null,
                        })
                    }
                >
                    <option value="">All statuses</option>
                    {statuses.map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </FilterSelect>
            </div>
            <DataTable
                label="Payout vouchers"
                columns={columns}
                data={vouchers.data}
                getRowId={(row) => String(row.id)}
                server={{
                    route: ({ mergeQuery }) => {
                        window.clearTimeout(timer.current);
                        return index({
                            query: { ...filters, ...size, ...mergeQuery },
                        });
                    },
                    pagination: vouchers,
                    paginationSummary: vouchers.total > 0 && (
                        <RowsSummary
                            pagination={vouchers}
                            noun={['voucher', 'vouchers']}
                            onSizeChange={(per_page) =>
                                visit({ ...filters, per_page })
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        icon={filtered ? SearchX : FileCheck}
                        title={
                            filtered
                                ? 'No matching vouchers'
                                : 'No payout vouchers yet'
                        }
                        description={
                            filtered
                                ? 'Try another search or status.'
                                : 'Payout vouchers are generated at the end of each commission cycle.'
                        }
                    >
                        {filtered && (
                            <Button variant="outline" onClick={clear}>
                                Reset filters
                            </Button>
                        )}
                    </EmptyState>
                }
            />
        </div>
    );
}
