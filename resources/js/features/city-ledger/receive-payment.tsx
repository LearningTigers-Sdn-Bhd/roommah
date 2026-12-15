import { useState } from 'react';
import InputError from '@/components/app/input-error';
import { OfficeField, type FieldSpec } from '@/components/app/office-field';
import { PropertyMoney } from '@/components/app/property-money';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Account, Method } from '@/features/city-ledger/payment-types';
import { useDetailPreview } from '@/hooks/use-detail-preview';
import { usePermissions } from '@/hooks/use-permissions';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import {
    referenceCheck,
    store,
} from '@/routes/finance/city-ledger/companies/payments';
export function ReceivePayment({
    company,
    property,
    methods,
}: {
    company: Account;
    property: string;
    methods: Method[];
}) {
    const [open, setOpen] = useState(false);
    const { can } = usePermissions();
    const form = useRefusableForm({
        amount: '',
        reference: '',
        payment_method_id: '',
        notes: '',
        received_on: '',
        allocate: false,
        idempotency_key: '',
    });
    const data = form.data;
    const check = useDetailPreview<{ warnings: string[] }>(data);
    const method = methods.find((m) => String(m.id) === data.payment_method_id);
    const args = { property, company: company.id };
    const busy = check.pending || form.processing;
    const fields: FieldSpec[] = [
        {
            name: 'payment_method_id',
            label: 'Method',
            required: true,
            options: {
                '': 'Choose method',
                ...Object.fromEntries(methods.map((m) => [m.id, m.name])),
            },
        },
        { name: 'amount', type: 'money', label: 'Amount', required: true },
        {
            name: 'reference',
            label: 'Reference',
            required: method?.requires_reference,
            maxLength: 100,
        },
        {
            name: 'received_on',
            type: 'date',
            label: 'Received on (defaults to business date)',
        },
        { name: 'notes', type: 'textarea', label: 'Notes', maxLength: 500 },
    ];
    if (can('city-ledger.allocate'))
        fields.push({
            name: 'allocate',
            label: 'Apply to oldest due invoices first',
            type: 'checkbox',
        });
    return (
        <Dialog
            open={open}
            onOpenChange={(v) => {
                if (busy) return;
                if (v && !data.idempotency_key)
                    form.setData('idempotency_key', crypto.randomUUID());
                setOpen(v);
            }}
        >
            <DialogTrigger asChild>
                <Button>Receive payment</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Receive payment · {company.name}</DialogTitle>
                    <DialogDescription>
                        Check the reference before posting. Unallocated money
                        stays on account.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (!busy && !check.preview)
                            void check.load(referenceCheck(args));
                    }}
                >
                    <fieldset className="grid gap-3" disabled={busy}>
                        {fields.map((field) => {
                            const key = field.name as keyof typeof data;
                            return (
                                <OfficeField
                                    key={key}
                                    field={field}
                                    value={data[key]}
                                    error={
                                        form.errors[key] ?? check.errors?.[key]
                                    }
                                    change={(v) => {
                                        form.clearErrors();
                                        form.setData({ ...data, [key]: v });
                                    }}
                                />
                            );
                        })}
                    </fieldset>
                    <InputError
                        role="alert"
                        message={
                            form.refusal ||
                            check.errors?.form ||
                            Object.values(form.errors).join(' ')
                        }
                    />
                    {check.preview ? (
                        <section className="grid gap-3 rounded-lg border p-3 text-sm">
                            <p>
                                Record <PropertyMoney amount={data.amount} /> by{' '}
                                {method?.name} for {company.name}?
                            </p>
                            {check.preview.warnings.map((w, i) => (
                                <p
                                    key={i}
                                    role="alert"
                                    className="font-medium text-amber-800 dark:text-amber-200"
                                >
                                    {w}
                                </p>
                            ))}
                            <Button
                                type="button"
                                disabled={busy}
                                onClick={() =>
                                    form.send(store(args), () => {
                                        form.setData({
                                            amount: '',
                                            reference: '',
                                            payment_method_id: '',
                                            notes: '',
                                            received_on: '',
                                            allocate: false,
                                            idempotency_key: '',
                                        });
                                        setOpen(false);
                                    })
                                }
                            >
                                Confirm payment
                            </Button>
                        </section>
                    ) : (
                        <Button disabled={busy}>
                            {check.pending ? 'Checking…' : 'Review payment'}
                        </Button>
                    )}
                </form>
            </DialogContent>
        </Dialog>
    );
}
