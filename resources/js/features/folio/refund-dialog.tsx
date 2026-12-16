import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import {
    refund,
    refundCredit,
} from '@/actions/App/Http/Controllers/Reservations/ReservationPaymentController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

function newKey(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `ref-${Date.now()}`;
}

import events from '@/routes/events';

export function RefundDialog({
    property,
    reservationId,
    eventId,
    folioId,
    paymentRow,
    creditAmount,
    paymentMethods,
    currency,
    decimals,
    onClose,
}: {
    property: string;

    folioId: number;
    paymentRow?: App.Data.Folio.FolioRowData;
    creditAmount?: string;
    paymentMethods: App.Data.Folio.FolioTabData['paymentMethods'];
    currency: string;
    decimals: number;
    onClose: () => void;
} & (
    | { reservationId: number; eventId?: never }
    | { eventId: number; reservationId?: never }
)) {
    const [discard, setDiscard] = useState(false);
    const [idempotencyKey] = useState(newKey);
    const isPayment = !!paymentRow?.paymentId;

    const form = useRefusableForm({
        amount: isPayment
            ? (paymentRow.refundable ?? '')
            : (creditAmount?.replace(/^-/, '') ?? ''),
        payment_method_id: '',
        reason: '',
        reference: '',
        notes: '',
        idempotency_key: idempotencyKey,
    });

    form.transform((values) => ({
        ...values,
        payment_method_id: values.payment_method_id
            ? Number(values.payment_method_id)
            : null,
        reference: values.reference || null,
        notes: values.notes || null,
    }));

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const action =
        eventId !== undefined
            ? isPayment
                ? events.folios.payments.refunds.store([
                      property,
                      eventId,
                      folioId,
                      paymentRow.paymentId!,
                  ])
                : events.folios.refundCredit.store([property, eventId, folioId])
            : isPayment
              ? refund({
                    property,
                    reservation: reservationId,
                    folio: folioId,
                    payment: paymentRow.paymentId!,
                })
              : refundCredit({
                    property,
                    reservation: reservationId,
                    folio: folioId,
                });

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-xl">
                <DialogHeader className="pr-5">
                    <DialogTitle>
                        {isPayment ? 'Refund payment' : 'Refund folio credit'}
                    </DialogTitle>
                    <DialogDescription>
                        Posts a refund entry on the open business date.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (form.processing) return;
                        form.send(action, onClose);
                    }}
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 grid-cols-1 gap-4"
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="refund_amount">
                                    Amount
                                </FieldLabel>
                                <MoneyInput
                                    id="refund_amount"
                                    currency={currency}
                                    decimals={decimals}
                                    value={form.data.amount}
                                    onValueChange={(v) =>
                                        form.setData('amount', v)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.amount}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="refund_method">
                                    Refund method (optional)
                                </FieldLabel>
                                <EnumSelect
                                    id="refund_method"
                                    value={
                                        form.data.payment_method_id || 'same'
                                    }
                                    options={[
                                        {
                                            value: 'same',
                                            label: 'Original method',
                                        },
                                        ...paymentMethods.map((m) => ({
                                            value: String(m.id),
                                            label: m.name,
                                        })),
                                    ]}
                                    onValueChange={(v) =>
                                        form.setData(
                                            'payment_method_id',
                                            v === 'same' ? '' : v,
                                        )
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.payment_method_id}
                                />
                            </Field>
                        </div>
                        <Field>
                            <FieldLabel htmlFor="refund_reason">
                                Reason
                            </FieldLabel>
                            <Input
                                id="refund_reason"
                                maxLength={255}
                                value={form.data.reason}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.reason}
                            />
                        </Field>
                        {isPayment && (
                            <Field>
                                <FieldLabel htmlFor="refund_reference">
                                    Reference (optional)
                                </FieldLabel>
                                <Input
                                    id="refund_reference"
                                    maxLength={100}
                                    value={form.data.reference}
                                    onChange={(e) =>
                                        form.setData(
                                            'reference',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.reference}
                                />
                            </Field>
                        )}
                        <Field>
                            <FieldLabel htmlFor="refund_notes">
                                Notes (optional)
                            </FieldLabel>
                            <Textarea
                                id="refund_notes"
                                maxLength={500}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.notes}
                            />
                        </Field>
                    </fieldset>
                    {Object.entries(form.errors)
                        .filter(
                            ([k]) =>
                                ![
                                    'amount',
                                    'payment_method_id',
                                    'reason',
                                    'reference',
                                    'notes',
                                ].includes(k),
                        )
                        .map(([k, msg]) => (
                            <InputError
                                key={k}
                                role="alert"
                                message={
                                    typeof msg === 'string' ? msg : undefined
                                }
                            />
                        ))}
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.data.amount}
                        label="Record refund"
                        onCancel={close}
                    />
                </form>
                <UnsavedChangesDialog
                    open={discard}
                    onOpenChange={setDiscard}
                    onDiscard={onClose}
                />
            </DialogContent>
        </Dialog>
    );
}
