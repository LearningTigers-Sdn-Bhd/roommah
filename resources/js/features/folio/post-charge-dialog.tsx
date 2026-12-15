import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    storeCharge,
    storeUnitCharge,
} from '@/actions/App/Http/Controllers/Reservations/ReservationFolioController';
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

export function PostChargeDialog({
    property,
    reservationId,
    folio,
    chargeItems,
    currency,
    decimals,
    businessDate,
    onClose,
}: {
    property: string;
    reservationId: number;
    folio: App.Data.Folio.FolioData;
    chargeItems: App.Data.Folio.FolioTabData['chargeItems'];
    currency: string;
    decimals: number;
    businessDate: string;
    onClose: () => void;
}) {
    const [discard, setDiscard] = useState(false);
    const firstItem = chargeItems[0];
    const firstUnit = folio.postUnits[0];
    const folioId = Number(folio.key);
    const hasNumericId = Number.isInteger(folioId) && folioId > 0;

    const form = useForm({
        charge_item_id: firstItem ? String(firstItem.id) : '',
        reservation_unit_id: firstUnit ? String(firstUnit.id) : '',
        quantity: '1',
        amount: firstItem?.default_amount ?? '',
        description: '',
        service_date: businessDate,
        notes: '',
    });

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const action = hasNumericId
        ? storeCharge({ property, reservation: reservationId, folio: folioId })
        : storeUnitCharge({
              property,
              reservation: reservationId,
              unit: Number(form.data.reservation_unit_id),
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
                    <DialogTitle>Post charge</DialogTitle>
                    <DialogDescription>
                        Posts a new immutable charge line to {folio.name} on the
                        open business date.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (form.processing) return;
                        form.submit(action, {
                            preserveScroll: true,
                            onSuccess: onClose,
                        });
                    }}
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 grid-cols-1 gap-4"
                    >
                        <Field>
                            <FieldLabel htmlFor="charge_item_id">
                                Charge item
                            </FieldLabel>
                            <EnumSelect
                                id="charge_item_id"
                                value={form.data.charge_item_id}
                                options={chargeItems.map((i) => ({
                                    value: String(i.id),
                                    label: i.name,
                                }))}
                                onValueChange={(value) => {
                                    const found = chargeItems.find(
                                        (i) => String(i.id) === value,
                                    );
                                    form.setData({
                                        ...form.data,
                                        charge_item_id: value,
                                        amount:
                                            found?.default_amount ??
                                            form.data.amount,
                                    });
                                }}
                            />
                            <InputError
                                role="alert"
                                message={form.errors.charge_item_id}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="charge_unit_id">
                                Stay unit
                            </FieldLabel>
                            <EnumSelect
                                id="charge_unit_id"
                                value={form.data.reservation_unit_id}
                                options={folio.postUnits.map((u) => ({
                                    value: String(u.id),
                                    label: u.label,
                                }))}
                                onValueChange={(value) =>
                                    form.setData('reservation_unit_id', value)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.reservation_unit_id}
                            />
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field>
                                <FieldLabel htmlFor="charge_qty">
                                    Quantity
                                </FieldLabel>
                                <Input
                                    id="charge_qty"
                                    type="number"
                                    min={1}
                                    max={999}
                                    value={form.data.quantity}
                                    onChange={(e) =>
                                        form.setData('quantity', e.target.value)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.quantity}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="charge_amount">
                                    Unit amount
                                </FieldLabel>
                                <MoneyInput
                                    id="charge_amount"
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
                                    <span>Service date</span>
                                </FieldLabel>
                                <DatePicker
                                    label="Service date"
                                    businessDate={businessDate}
                                    value={form.data.service_date}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'service_date',
                                            value ?? '',
                                        )
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.service_date}
                                />
                            </Field>
                        </div>
                        <Field>
                            <FieldLabel htmlFor="charge_description">
                                Description (optional)
                            </FieldLabel>
                            <Input
                                id="charge_description"
                                maxLength={200}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.description}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="charge_notes">
                                Notes (optional)
                            </FieldLabel>
                            <Textarea
                                id="charge_notes"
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
                                    'charge_item_id',
                                    'reservation_unit_id',
                                    'quantity',
                                    'amount',
                                    'service_date',
                                    'description',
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
                    <SaveBar
                        processing={form.processing}
                        disabled={
                            !form.data.charge_item_id ||
                            !form.data.reservation_unit_id ||
                            !form.data.amount
                        }
                        label="Post charge"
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
