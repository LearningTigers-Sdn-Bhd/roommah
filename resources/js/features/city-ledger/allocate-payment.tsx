import { useState } from 'react';
import InputError from '@/components/app/input-error';
import { OfficeField } from '@/components/app/office-field';
import { PropertyMoney } from '@/components/app/property-money';
import { ConfirmButton } from '@/components/app/confirm-button';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type {
    OpenInvoice,
    Payment,
} from '@/features/city-ledger/payment-types';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store } from '@/routes/finance/city-ledger/companies/payments/allocations';
export function AllocatePayment({
    payment,
    property,
    company,
    invoices,
}: {
    payment: Payment;
    property: string;
    company: number;
    invoices: OpenInvoice[];
}) {
    const [open, setOpen] = useState(false);
    const form = useRefusableForm({
        allocations: [] as { invoice_id: number; amount: string }[],
    });
    const rows = form.data.allocations;
    return (
        <Dialog
            open={open}
            onOpenChange={(v) => {
                if (!form.processing) setOpen(v);
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    Allocate
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Allocate {payment.receiptNumber}</DialogTitle>
                    <DialogDescription>
                        Available:{' '}
                        <PropertyMoney amount={payment.unallocated} />. Select
                        up to 100 open invoices.
                    </DialogDescription>
                </DialogHeader>
                {invoices.map((inv) => {
                    const idx = rows.findIndex((r) => r.invoice_id === inv.id);
                    return (
                        <div className="grid gap-2 border-b pb-3" key={inv.id}>
                            <label className="text-sm">
                                <input
                                    type="checkbox"
                                    checked={idx >= 0}
                                    disabled={idx < 0 && rows.length >= 100}
                                    onChange={(e) => {
                                        form.clearErrors();
                                        form.setData(
                                            'allocations',
                                            e.target.checked
                                                ? [
                                                      ...rows,
                                                      {
                                                          invoice_id: inv.id,
                                                          amount: '',
                                                      },
                                                  ]
                                                : rows.filter(
                                                      (r) =>
                                                          r.invoice_id !==
                                                          inv.id,
                                                  ),
                                        );
                                    }}
                                />{' '}
                                {inv.number} ·{' '}
                                <PropertyMoney amount={inv.balance} />
                            </label>
                            {idx >= 0 && (
                                <OfficeField
                                    field={{
                                        name: 'amount',
                                        label: 'Apply to ' + inv.number,
                                        type: 'money',
                                        required: true,
                                    }}
                                    value={rows[idx].amount}
                                    error={
                                        form.errors[
                                            `allocations.${idx}.amount`
                                        ] ??
                                        form.errors[
                                            `allocations.${idx}.invoice_id`
                                        ]
                                    }
                                    change={(v) =>
                                        form.setData(
                                            'allocations',
                                            rows.map((row, i) =>
                                                i === idx
                                                    ? {
                                                          ...row,
                                                          amount: String(v),
                                                      }
                                                    : row,
                                            ),
                                        )
                                    }
                                />
                            )}
                        </div>
                    );
                })}
                <InputError
                    message={form.refusal || form.errors.allocations}
                    role="alert"
                />
                <ConfirmButton
                    disabled={
                        form.processing ||
                        !rows.length ||
                        rows.some((r) => !r.amount)
                    }
                    title="Post allocations?"
                    description={
                        'Apply this receipt to ' +
                        rows.length +
                        ' invoices. Corrections require a reversal.'
                    }
                    confirmLabel="Allocate"
                    onConfirm={() =>
                        form.send(
                            store([property, company, payment.id]),
                            () => {
                                form.setData('allocations', []);
                                setOpen(false);
                            },
                        )
                    }
                >
                    Review allocations
                </ConfirmButton>
            </DialogContent>
        </Dialog>
    );
}
