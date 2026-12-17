import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    ArrowLeft,
    CalendarClock,
    CircleCheck,
    Hash,
    ReceiptText,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DataTable } from '@/components/app/data-table';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Stat, StatStrip } from '@/components/app/stat-strip';
import { malaysiaToday } from '@/lib/format-date';
import {
    approve,
    index as vouchersIndex,
    show,
    paid,
} from '@/routes/admin/commissions/vouchers';
import { store as storeAdjustment } from '@/routes/admin/commissions/vouchers/adjustments';

type Voucher = {
    id: number;
    number: string;
    currency: string;
    status: string;
    period_start: string;
    period_end: string;
    due_on: string;
    amount: string;
    paid_on: string | null;
    paid_reference: string | null;
};

type Line = {
    id: number;
    reservation_id: number | null;
    type: string;
    service: string | null;
    due_date: string;
    reason: string | null;
    amount: string;
};

type Props = {
    voucher: Voucher;
    adjustmentKey: string;
    lines: RowsPagination & { data: Line[] };
};

const words = (value: string) => (
    <span className="capitalize">{value.replaceAll('_', ' ')}</span>
);

const lineColumns = (currency: string): ColumnDef<Line>[] => [
    {
        accessorKey: 'due_date',
        header: 'Due date',
        cell: ({ row }) => <DateText value={row.original.due_date} />,
    },
    {
        accessorKey: 'type',
        header: 'Type',
        cell: ({ row }) => words(row.original.type),
    },
    {
        accessorKey: 'service',
        header: 'Service',
        cell: ({ row }) =>
            row.original.service ? words(row.original.service) : '—',
    },
    {
        accessorKey: 'reason',
        header: 'Reason',
        cell: ({ row }) => (
            <span className="block max-w-96 wrap-anywhere whitespace-normal">
                {row.original.reason ?? '—'}
            </span>
        ),
    },
    {
        accessorKey: 'amount',
        header: () => <span className="block text-right">Amount</span>,
        cell: ({ row }) => (
            <span className="block text-right font-medium tabular-nums">
                <MoneyText
                    amount={row.original.amount}
                    currency={currency}
                    decimals={2}
                />
            </span>
        ),
    },
];

export default function AdminVoucherShow({
    voucher,
    lines,
    adjustmentKey,
}: Props) {
    const [approving, setApproving] = useState(false);
    const paidForm = useForm({
        paid_on: malaysiaToday(),
        paid_reference: '',
    });
    const adjForm = useForm({
        amount: '',
        reason: '',
    });

    function handleApprove() {
        setApproving(true);
        router.put(
            approve.url(voucher.id),
            {},
            { preserveScroll: true, onFinish: () => setApproving(false) },
        );
    }

    function submitPaid(e: React.FormEvent) {
        e.preventDefault();
        paidForm.submit(paid(voucher.id), { preserveScroll: true });
    }

    function submitAdjustment(e: React.FormEvent) {
        e.preventDefault();
        adjForm.transform((data) => ({
            ...data,
            idempotency_key: adjustmentKey,
        }));
        adjForm.submit(storeAdjustment(voucher.id), {
            preserveScroll: true,
            onSuccess: () => adjForm.reset(),
        });
    }

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title={`Voucher ${voucher.number}`} />
            <Link
                href={vouchersIndex()}
                className="inline-flex w-fit items-center gap-1.5 text-[13px] font-medium text-primary hover:underline"
            >
                <ArrowLeft className="size-3.5" />
                Payout vouchers
            </Link>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-[22px] font-semibold tracking-tight">
                            Voucher {voucher.number}
                        </h1>
                        <StatusBadge
                            tone={
                                voucher.status === 'paid'
                                    ? 'success'
                                    : voucher.status === 'approved'
                                      ? 'neutral'
                                      : 'warning'
                            }
                        >
                            <span className="capitalize">{voucher.status}</span>
                        </StatusBadge>
                    </div>
                    <p className="text-[13px] text-muted-foreground">
                        Period <DateText value={voucher.period_start} /> to{' '}
                        <DateText value={voucher.period_end} />
                    </p>
                </div>
                {voucher.status === 'draft' && (
                    <ConfirmButton
                        disabled={approving}
                        title={`Approve voucher ${voucher.number}?`}
                        description="Approving locks the voucher lines and makes it visible to the property."
                        confirmLabel="Approve voucher"
                        onConfirm={handleApprove}
                    >
                        Approve voucher
                    </ConfirmButton>
                )}
            </header>

            <StatStrip>
                <Stat label="Voucher amount" icon={Wallet}>
                    <MoneyText
                        amount={voucher.amount}
                        currency={voucher.currency}
                        decimals={2}
                    />
                </Stat>
                <Stat label="Due on" icon={CalendarClock}>
                    <DateText value={voucher.due_on} />
                </Stat>
                <Stat label="Paid on" icon={CircleCheck}>
                    {voucher.paid_on ? (
                        <DateText value={voucher.paid_on} />
                    ) : (
                        'Unpaid'
                    )}
                </Stat>
                <Stat label="Payment reference" icon={Hash}>
                    <span className="wrap-anywhere">
                        {voucher.paid_reference ?? '—'}
                    </span>
                </Stat>
            </StatStrip>

            {voucher.status === 'draft' && (
                <form
                    onSubmit={submitAdjustment}
                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[12rem_1fr_auto] sm:items-end"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="adj-amount">Adjustment amount</Label>
                        <Input
                            id="adj-amount"
                            placeholder="-10.00 or 25.00"
                            value={adjForm.data.amount}
                            onChange={(e) =>
                                adjForm.setData('amount', e.target.value)
                            }
                            disabled={adjForm.processing}
                            required
                        />
                        <InputError message={adjForm.errors.amount} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="adj-reason">Reason</Label>
                        <Input
                            id="adj-reason"
                            value={adjForm.data.reason}
                            onChange={(e) =>
                                adjForm.setData('reason', e.target.value)
                            }
                            disabled={adjForm.processing}
                            required
                        />
                        <InputError message={adjForm.errors.reason} />
                    </div>
                    <Button type="submit" disabled={adjForm.processing}>
                        {adjForm.processing ? 'Adding…' : 'Add adjustment'}
                    </Button>
                </form>
            )}

            {voucher.status === 'approved' && (
                <form
                    onSubmit={submitPaid}
                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[12rem_1fr_auto] sm:items-end"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="paid-on">Paid on</Label>
                        <Input
                            id="paid-on"
                            type="date"
                            value={paidForm.data.paid_on}
                            onChange={(e) =>
                                paidForm.setData('paid_on', e.target.value)
                            }
                            disabled={paidForm.processing}
                            required
                        />
                        <InputError message={paidForm.errors.paid_on} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="paid-ref">
                            Bank / transfer reference
                        </Label>
                        <Input
                            id="paid-ref"
                            value={paidForm.data.paid_reference}
                            onChange={(e) =>
                                paidForm.setData(
                                    'paid_reference',
                                    e.target.value,
                                )
                            }
                            disabled={paidForm.processing}
                            required
                        />
                        <InputError message={paidForm.errors.paid_reference} />
                    </div>
                    <Button type="submit" disabled={paidForm.processing}>
                        {paidForm.processing ? 'Recording…' : 'Record payment'}
                    </Button>
                </form>
            )}

            <h2 className="mt-2 font-semibold">Voucher entries</h2>
            <DataTable
                label="Voucher entries"
                columns={lineColumns(voucher.currency)}
                data={lines.data}
                getRowId={(line) => String(line.id)}
                server={{
                    route: ({ mergeQuery }) =>
                        show(voucher.id, {
                            query: {
                                ...sizeQuery(lines.per_page, 50),
                                ...mergeQuery,
                            },
                        }),
                    pagination: lines,
                    paginationSummary: lines.total > 0 && (
                        <RowsSummary
                            pagination={lines}
                            noun={['entry', 'entries']}
                            onSizeChange={(per_page) =>
                                router.get(
                                    show.url(voucher.id, {
                                        query: { per_page },
                                    }),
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
                        icon={ReceiptText}
                        title="No entries attached to this voucher"
                    />
                }
            />
        </div>
    );
}
