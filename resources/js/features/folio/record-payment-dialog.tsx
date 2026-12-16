import { useGuestRequest } from '@/hooks/use-guest-request';
import events from '@/routes/events';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import {
    storeForFolio,
    storeForUnit,
} from '@/actions/App/Http/Controllers/Reservations/ReservationPaymentController';
import { DatePicker } from '@/components/app/date-picker';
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

function newIdempotencyKey(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `pay-${Date.now()}`;
}

export function RecordPaymentDialog({
    property,
    reservationId,
    eventId,
    folio,
    paymentMethods,
    paymentPurposes,
    currency,
    decimals,
    businessDate,
    onClose,
}: {
    property: string;

    folio: Pick<
        App.Data.Folio.FolioData,
        'key' | 'balance' | 'paymentUnitId' | 'name'
    >;
    paymentMethods: App.Data.Folio.FolioTabData['paymentMethods'];
    paymentPurposes: App.Data.Folio.FolioTabData['paymentPurposes'];
    currency: string;
    decimals: number;
    businessDate: string;
    onClose: () => void;
} & (
    | { reservationId: number; eventId?: never }
    | { eventId: number; reservationId?: never }
)) {
    const [discard, setDiscard] = useState(false);
    const [idempotencyKey] = useState(newIdempotencyKey);
    const folioId = Number(folio.key);
    const hasNumericId = Number.isInteger(folioId) && folioId > 0;
    const defaultAmount =
        folio.balance &&
        !folio.balance.startsWith('-') &&
        folio.balance !== '0.00'
            ? folio.balance
            : '';

    const form = useRefusableForm({
        payment_method_id: paymentMethods[0]
            ? String(paymentMethods[0].id)
            : '',
        purpose:
            paymentPurposes[1]?.value ??
            paymentPurposes[0]?.value ??
            'settlement',
        amount: defaultAmount,
        reference: '',
        received_on: businessDate,
        notes: '',
        idempotency_key: idempotencyKey,
    });

    const selectedMethod = paymentMethods.find(
        (m) => String(m.id) === form.data.payment_method_id,
    );

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const preview = useGuestRequest();
    const action =
        eventId !== undefined
            ? events.folios.payments.store([property, eventId, folioId])
            : hasNumericId
              ? storeForFolio({
                    property,
                    reservation: reservationId,
                    folio: folioId,
                })
              : storeForUnit({
                    property,
                    reservation: reservationId,
                    unit: folio.paymentUnitId ?? 0,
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
                    <DialogTitle>Record payment</DialogTitle>
                    <DialogDescription>
                        Record a payment on {folio.name}.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={async (e) => {
                        e.preventDefault();
                        if (form.processing) return;
                        if (eventId) {
                            const result = await preview.send<{
                                quote: {
                                    total: string;
                                    surcharge: string;
                                    surcharge_tax: string;
                                };
                            }>(events.payments.quote([property, eventId]), {
                                payment_method_id: form.data.payment_method_id,
                                amount: form.data.amount,
                            });
                            if (
                                !result ||
                                !window.confirm(
                                    'Record ' +
                                        currency +
                                        ' ' +
                                        result.quote.total +
                                        ' including surcharge ' +
                                        result.quote.surcharge +
                                        ' and surcharge tax ' +
                                        result.quote.surcharge_tax +
                                        '?',
                                )
                            )
                                return;
                        }
                        form.send(action, onClose);
                    }}
                >
                    <p role="status">
                        {preview.pending
                            ? 'Checking payment…'
                            : preview.message}
                    </p>
                    <fieldset
                        disabled={form.processing || preview.pending}
                        className="grid min-w-0 grid-cols-1 gap-4"
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="pay_method">
                                    Payment method
                                </FieldLabel>
                                <EnumSelect
                                    id="pay_method"
                                    value={form.data.payment_method_id}
                                    options={paymentMethods.map((m) => ({
                                        value: String(m.id),
                                        label: m.name,
                                    }))}
                                    onValueChange={(value) =>
                                        form.setData('payment_method_id', value)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.payment_method_id}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="pay_purpose">
                                    Purpose
                                </FieldLabel>
                                <EnumSelect
                                    id="pay_purpose"
                                    value={form.data.purpose}
                                    options={paymentPurposes}
                                    onValueChange={(value) =>
                                        form.setData('purpose', value)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.purpose}
                                />
                            </Field>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="pay_amount">
                                    Amount
                                </FieldLabel>
                                <MoneyInput
                                    id="pay_amount"
                                    currency={currency}
                                    decimals={decimals}
                                    value={form.data.amount}
                                    onValueChange={(value) =>
                                        form.setData('amount', value)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.amount}
                                />
                            </Field>
                            <Field>
                                <FieldLabel asChild>
                                    <span>Received on</span>
                                </FieldLabel>
                                <DatePicker
                                    label="Received on"
                                    businessDate={businessDate}
                                    value={form.data.received_on}
                                    onValueChange={(value) =>
                                        form.setData('received_on', value ?? '')
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.received_on}
                                />
                            </Field>
                        </div>
                        <Field>
                            <FieldLabel htmlFor="pay_reference">
                                Reference
                                {selectedMethod?.requires_reference
                                    ? ''
                                    : ' (optional)'}
                            </FieldLabel>
                            <Input
                                id="pay_reference"
                                maxLength={100}
                                required={selectedMethod?.requires_reference}
                                value={form.data.reference}
                                onChange={(e) =>
                                    form.setData('reference', e.target.value)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.reference}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="pay_notes">
                                Notes (optional)
                            </FieldLabel>
                            <Textarea
                                id="pay_notes"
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
                                    'payment_method_id',
                                    'purpose',
                                    'amount',
                                    'received_on',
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
                        disabled={
                            !form.data.payment_method_id || !form.data.amount
                        }
                        label="Record payment"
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
