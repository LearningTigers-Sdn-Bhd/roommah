import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { PageLinks } from '@/components/app/page-links';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { payoutToday } from '@/lib/format-date';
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
    lines: {
        data: Line[];
        current_page: number;
        last_page: number;
        total: number;
    };
};

export default function AdminVoucherShow({
    voucher,
    lines,
    adjustmentKey,
}: Props) {
    const [approving, setApproving] = useState(false);
    const paidForm = useForm({
        paid_on: payoutToday(),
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
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Voucher ${voucher.number}`} />
            <div className="text-sm">
                <Link href={vouchersIndex()} className="underline">
                    Payout vouchers
                </Link>
            </div>
            <PageHeader
                title={`Voucher ${voucher.number}`}
                description={
                    <>
                        Period <DateText value={voucher.period_start} /> to{' '}
                        <DateText value={voucher.period_end} /> · Due{' '}
                        <DateText value={voucher.due_on} />
                    </>
                }
                actions={
                    <div className="flex items-center gap-2">
                        <StatusBadge
                            tone={
                                voucher.status === 'paid'
                                    ? 'success'
                                    : voucher.status === 'approved'
                                      ? 'neutral'
                                      : 'warning'
                            }
                        >
                            {voucher.status}
                        </StatusBadge>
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
                    </div>
                }
            />

            <section className="grid gap-3 rounded-xl border p-5 sm:grid-cols-3">
                <div className="text-sm">
                    <p className="text-muted-foreground">Voucher amount</p>
                    <p className="mt-1 text-2xl font-semibold">
                        <MoneyText
                            amount={String(voucher.amount)}
                            currency={voucher.currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="text-sm">
                    <p className="text-muted-foreground">Paid on</p>
                    <p className="mt-1 font-medium">
                        {voucher.paid_on ? (
                            <DateText value={voucher.paid_on} />
                        ) : (
                            'Unpaid'
                        )}
                    </p>
                </div>
                <div className="text-sm">
                    <p className="text-muted-foreground">Payment reference</p>
                    <p className="mt-1 font-mono text-xs">
                        {voucher.paid_reference ?? '—'}
                    </p>
                </div>
            </section>

            {voucher.status === 'draft' && (
                <form
                    onSubmit={submitAdjustment}
                    className="grid gap-3 rounded-xl border p-5 sm:grid-cols-[12rem_1fr_auto] sm:items-end"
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
                    className="grid gap-3 rounded-xl border p-5 sm:grid-cols-[12rem_1fr_auto] sm:items-end"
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

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Voucher entries</h2>
                {!lines.data.length ? (
                    <EmptyState title="No entries attached to this voucher" />
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Due date</th>
                                    <th className="px-4 py-2.5">Type</th>
                                    <th className="px-4 py-2.5">Service</th>
                                    <th className="px-4 py-2.5">Reason</th>
                                    <th className="px-4 py-2.5 text-right">
                                        Amount
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {lines.data.map((line) => (
                                    <tr key={line.id}>
                                        <td className="px-4 py-2.5">
                                            <DateText value={line.due_date} />
                                        </td>
                                        <td className="px-4 py-2.5 capitalize">
                                            {line.type.replaceAll('_', ' ')}
                                        </td>
                                        <td className="px-4 py-2.5 capitalize">
                                            {line.service?.replaceAll(
                                                '_',
                                                ' ',
                                            ) ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5 text-muted-foreground">
                                            {line.reason ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-medium">
                                            <MoneyText
                                                amount={line.amount}
                                                currency={voucher.currency}
                                                decimals={2}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <PageLinks
                    pagination={lines}
                    href={(page) => show.url(voucher.id, { query: { page } })}
                />
            </section>
        </div>
    );
}
