import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import { voidMethod } from '@/actions/App/Http/Controllers/Reservations/ReservationPaymentController';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';

function newKey(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `void-${Date.now()}`;
}

import events from '@/routes/events';

export function VoidPaymentDialog({
    property,
    reservationId,
    eventId,
    folioId,
    paymentRow,
    onClose,
}: {
    property: string;

    folioId: number;
    paymentRow: App.Data.Folio.FolioRowData;
    onClose: () => void;
} & (
    | { reservationId: number; eventId?: never }
    | { eventId: number; reservationId?: never }
)) {
    const [idempotencyKey] = useState(newKey);
    const form = useRefusableForm({
        notes: '',
        idempotency_key: idempotencyKey,
    });

    const action = eventId
        ? events.folios.payments.void([
              property,
              eventId,
              folioId,
              paymentRow.paymentId!,
          ])
        : voidMethod({
              property,
              reservation: reservationId!,
              folio: folioId,
              payment: paymentRow.paymentId!,
          });

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-lg">
                <DialogHeader className="pr-5">
                    <DialogTitle>Void payment</DialogTitle>
                    <DialogDescription>
                        Void {paymentRow.description} on the open business date.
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
                    <Field>
                        <FieldLabel htmlFor="void_notes">
                            Notes (optional)
                        </FieldLabel>
                        <Textarea
                            id="void_notes"
                            maxLength={500}
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                        />
                        <InputError role="alert" message={form.errors.notes} />
                    </Field>
                    {Object.entries(form.errors)
                        .filter(([k]) => k !== 'notes')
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
                        label="Void payment"
                        onCancel={onClose}
                    />
                </form>
            </DialogContent>
        </Dialog>
    );
}
