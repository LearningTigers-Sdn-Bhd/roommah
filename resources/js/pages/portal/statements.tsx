import { SelectBox } from '@/components/app/select-box';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import {
    StatementLines,
    type StatementDetails,
} from '@/components/app/statement-lines';
import { PropertyMoney } from '@/components/app/property-money';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { statements } from '@/routes/portal';
import { pdf as invoicePdf } from '@/routes/portal/invoices';
import {
    file as proofFile,
    store as storeProof,
} from '@/routes/portal/payment-proofs';
import { receipt as paymentReceipt } from '@/routes/portal/payments';
import { pdf as statementsPdf } from '@/routes/portal/statements';

type Props = {
    company: { id: number; name: string };
    statement: StatementDetails;
    summary: {
        balance: string;
        overdue: string;
        credit: string;
        open_count: number;
    };
    invoices: {
        id: number;
        number: string;
        type_label: string;
        issued_on: string;
        due_on: string | null;
        amount: string;
        status: string;
        status_label: string;
    }[];
    payments: {
        id: number;
        receipt_number: string;
        received_on: string;
        method: string;
        amount: string;
    }[];
    proofs: {
        id: number;
        amount: string;
        reference: string | null;
        status: string;
        status_label: string;
        sent_on: string | null;
        invoice_number: string | null;
        reject_reason: string | null;
    }[];
    canSendProof: boolean;
    currency: string;
};

export default function PortalStatements({
    company,
    statement,
    summary,
    invoices,
    payments,
    proofs,
    canSendProof,
    currency,
}: Props) {
    const { currentProperty, errors } = usePage().props;
    const propertyCode = currentProperty?.code ?? '';
    const [fileKey, setFileKey] = useState(0);
    const [from, setFrom] = useState(statement.from ?? '');
    const [to, setTo] = useState(statement.to ?? '');
    const proofForm = useForm<{
        ar_invoice_id: string;
        amount: string;
        reference: string;
        file: File | null;
    }>({
        ar_invoice_id: '',
        amount: '',
        reference: '',
        file: null,
    });

    function applyRange(e: React.FormEvent) {
        e.preventDefault();
        if (!propertyCode) return;
        const query: Record<string, string> = {};
        if (from) query.from = from;
        if (to) query.to = to;
        router.get(statements.url(propertyCode, { query }));
    }

    function submitProof(e: React.FormEvent) {
        e.preventDefault();
        if (!propertyCode) return;
        proofForm.transform((d) => ({
            ar_invoice_id: d.ar_invoice_id ? Number(d.ar_invoice_id) : null,
            amount: d.amount,
            reference: d.reference || null,
            file: d.file,
        }));
        proofForm.submit(storeProof(propertyCode), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                proofForm.reset();
                // The browser keeps the old file name until the input is replaced.
                setFileKey((key) => key + 1);
            },
        });
    }

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Statements · ${company.name}`} />
            <PageHeader
                title="Statements, invoices & payment slips"
                description={company.name}
                actions={
                    propertyCode ? (
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={statementsPdf.url(propertyCode, {
                                    query: {
                                        from: statement.from,
                                        to: statement.to,
                                    },
                                })}
                            >
                                Statement PDF
                            </a>
                        </Button>
                    ) : null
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
                    <p className="text-muted-foreground">Credit</p>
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

            <form
                onSubmit={applyRange}
                className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            >
                <div className="grid gap-1">
                    <Label htmlFor="stmt-from">From</Label>
                    <Input
                        id="stmt-from"
                        type="date"
                        value={from}
                        onChange={(e) => setFrom(e.target.value)}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="stmt-to">To</Label>
                    <Input
                        id="stmt-to"
                        type="date"
                        value={to}
                        onChange={(e) => setTo(e.target.value)}
                    />
                </div>
                <Button type="submit" variant="secondary">
                    Update statement
                </Button>
                <InputError message={errors.from ?? errors.to} />
            </form>
            <section className="grid min-w-0 gap-3">
                <h2 className="font-semibold">
                    Statement from <DateText value={statement.from} /> to{' '}
                    <DateText value={statement.to} />
                </h2>
                <div className="flex flex-wrap gap-5 text-sm">
                    <span>
                        Opening balance{' '}
                        <PropertyMoney amount={statement.openingBalance} />
                    </span>
                    <span>
                        Closing balance{' '}
                        <PropertyMoney amount={statement.closingBalance} />
                    </span>
                </div>
                <StatementLines lines={statement.lines} />
            </section>

            {canSendProof && propertyCode && (
                <form
                    onSubmit={submitProof}
                    className="grid gap-3 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <h2 className="font-semibold sm:col-span-2 lg:col-span-4">
                        Upload payment proof
                    </h2>
                    <div className="grid gap-1.5">
                        <Label htmlFor="proof-invoice">
                            Invoice (optional)
                        </Label>
                        <SelectBox
                            id="proof-invoice"
                            className="rounded-md border bg-background px-3 py-2 text-sm"
                            value={proofForm.data.ar_invoice_id}
                            onChange={(e) =>
                                proofForm.setData(
                                    'ar_invoice_id',
                                    e.target.value,
                                )
                            }
                        >
                            <option value="">General payment</option>
                            {invoices.map((inv) => (
                                <option key={inv.id} value={String(inv.id)}>
                                    {inv.number} ({inv.amount})
                                </option>
                            ))}
                        </SelectBox>
                        <InputError message={proofForm.errors.ar_invoice_id} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="proof-amount">
                            Amount ({currency})
                        </Label>
                        <Input
                            id="proof-amount"
                            placeholder="100.00"
                            value={proofForm.data.amount}
                            onChange={(e) =>
                                proofForm.setData('amount', e.target.value)
                            }
                            required
                        />
                        <InputError message={proofForm.errors.amount} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="proof-ref">Bank reference</Label>
                        <Input
                            id="proof-ref"
                            value={proofForm.data.reference}
                            onChange={(e) =>
                                proofForm.setData('reference', e.target.value)
                            }
                        />
                        <InputError message={proofForm.errors.reference} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="proof-file">
                            Slip file (PDF/image)
                        </Label>
                        <Input
                            key={fileKey}
                            id="proof-file"
                            type="file"
                            accept=".pdf,image/*"
                            onChange={(e) =>
                                proofForm.setData(
                                    'file',
                                    e.target.files?.[0] ?? null,
                                )
                            }
                            required
                        />
                        <InputError message={proofForm.errors.file} />
                    </div>
                    <div className="sm:col-span-2 lg:col-span-4">
                        <Button type="submit" disabled={proofForm.processing}>
                            {proofForm.processing
                                ? 'Uploading…'
                                : 'Upload payment slip'}
                        </Button>
                    </div>
                </form>
            )}

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Invoices</h2>
                {!invoices.length ? (
                    <EmptyState title="No invoices issued yet" />
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Number</th>
                                    <th className="px-4 py-2.5">Type</th>
                                    <th className="px-4 py-2.5">Issued</th>
                                    <th className="px-4 py-2.5">Due</th>
                                    <th className="px-4 py-2.5">Status</th>
                                    <th className="px-4 py-2.5 text-right">
                                        Amount
                                    </th>
                                    <th className="px-4 py-2.5 text-right">
                                        PDF
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {invoices.map((inv) => (
                                    <tr key={inv.id}>
                                        <td className="px-4 py-2.5 font-mono text-xs">
                                            {inv.number}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {inv.type_label}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <DateText value={inv.issued_on} />
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {inv.due_on ? (
                                                <DateText value={inv.due_on} />
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <StatusBadge tone="neutral">
                                                {inv.status_label}
                                            </StatusBadge>
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-medium">
                                            <MoneyText
                                                amount={inv.amount}
                                                currency={currency}
                                                decimals={2}
                                            />
                                        </td>
                                        <td className="px-4 py-2.5 text-right">
                                            {propertyCode && (
                                                <a
                                                    href={invoicePdf.url({
                                                        property: propertyCode,
                                                        invoice: inv.id,
                                                    })}
                                                    className="underline"
                                                >
                                                    PDF
                                                </a>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <div className="grid gap-6 lg:grid-cols-2">
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Payments</h2>
                    {!payments.length ? (
                        <EmptyState title="No payments recorded yet" />
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {payments.map((p) => (
                                <li
                                    key={p.id}
                                    className="flex flex-wrap items-center justify-between gap-2 p-3"
                                >
                                    <div>
                                        <p className="font-mono text-xs font-medium">
                                            {p.receipt_number}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <DateText value={p.received_on} /> ·{' '}
                                            {p.method}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <MoneyText
                                            amount={p.amount}
                                            currency={currency}
                                            decimals={2}
                                        />
                                        {propertyCode && (
                                            <a
                                                href={paymentReceipt.url({
                                                    property: propertyCode,
                                                    payment: p.id,
                                                })}
                                                className="text-xs underline"
                                            >
                                                Receipt
                                            </a>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Uploaded payment slips</h2>
                    {!proofs.length ? (
                        <EmptyState title="No payment slips uploaded yet" />
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {proofs.map((proof) => (
                                <li
                                    key={proof.id}
                                    className="flex flex-wrap items-center justify-between gap-2 p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            <MoneyText
                                                amount={proof.amount}
                                                currency={currency}
                                                decimals={2}
                                            />
                                            {proof.invoice_number
                                                ? ` · ${proof.invoice_number}`
                                                : ''}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {proof.sent_on ? (
                                                <DateText
                                                    value={proof.sent_on}
                                                />
                                            ) : (
                                                ''
                                            )}
                                            {proof.reference
                                                ? ` · Ref: ${proof.reference}`
                                                : ''}
                                        </p>
                                        {proof.reject_reason && (
                                            <p className="text-xs text-destructive">
                                                Rejected: {proof.reject_reason}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <StatusBadge
                                            tone={
                                                proof.status === 'accepted'
                                                    ? 'success'
                                                    : proof.status ===
                                                        'rejected'
                                                      ? 'danger'
                                                      : 'warning'
                                            }
                                        >
                                            {proof.status_label}
                                        </StatusBadge>
                                        {propertyCode && (
                                            <a
                                                href={proofFile.url({
                                                    property: propertyCode,
                                                    proof: proof.id,
                                                })}
                                                className="text-xs underline"
                                            >
                                                View file
                                            </a>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </div>
    );
}
