import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { splitLine } from '@/actions/App/Http/Controllers/Reservations/ReservationRoutingController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { MoneyText } from '@/components/app/money-text';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

export function SplitLineDialog({
    property,
    reservationId,
    folioId,
    row,
    folios,
    currency,
    decimals,
    onClose,
}: {
    property: string;
    reservationId: number;
    folioId: number;
    row: App.Data.Folio.FolioRowData;
    folios: App.Data.Folio.FolioRailItemData[];
    currency: string;
    decimals: number;
    onClose: () => void;
}) {
    const [discard, setDiscard] = useState(false);
    const openFolios = folios.filter((f) => f.status === 'open');
    const secondFolio =
        openFolios.find((f) => Number(f.key) !== folioId) ?? openFolios[0];

    const form = useForm({
        parts: [
            { folio_id: String(folioId), amount: '' },
            { folio_id: secondFolio?.key ?? String(folioId), amount: '' },
        ],
        reason: '',
    });

    form.transform((values) => ({
        parts: values.parts.map((p) => ({
            folio_id: Number(p.folio_id),
            amount: p.amount,
        })),
        reason: values.reason,
    }));

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const action = splitLine({
        property,
        reservation: reservationId,
        folio: folioId,
        line: row.lineId!,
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
                    <DialogTitle>Split folio line</DialogTitle>
                    <DialogDescription>
                        Split {row.description} (
                        <MoneyText
                            amount={row.amount}
                            currency={currency}
                            decimals={decimals}
                        />
                        ) across two or more open folios.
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
                    <div className="space-y-3">
                        {form.data.parts.map((part, idx) => (
                            <div
                                key={idx}
                                className="grid items-end gap-2 sm:grid-cols-[minmax(0,1fr)_9rem_auto]"
                            >
                                <Field>
                                    <FieldLabel htmlFor={`split-folio-${idx}`}>
                                        Target folio #{idx + 1}
                                    </FieldLabel>
                                    <EnumSelect
                                        id={`split-folio-${idx}`}
                                        value={part.folio_id}
                                        options={openFolios.map((f) => ({
                                            value: f.key,
                                            label: f.name,
                                        }))}
                                        onValueChange={(val) =>
                                            form.setData(
                                                'parts',
                                                form.data.parts.map((p, i) =>
                                                    i === idx
                                                        ? {
                                                              ...p,
                                                              folio_id: val,
                                                          }
                                                        : p,
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                                <Field>
                                    <FieldLabel htmlFor={`split-amount-${idx}`}>
                                        Amount
                                    </FieldLabel>
                                    <MoneyInput
                                        id={`split-amount-${idx}`}
                                        currency={currency}
                                        decimals={decimals}
                                        value={part.amount}
                                        onValueChange={(val) =>
                                            form.setData(
                                                'parts',
                                                form.data.parts.map((p, i) =>
                                                    i === idx
                                                        ? { ...p, amount: val }
                                                        : p,
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                                {form.data.parts.length > 2 && (
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        aria-label={`Remove split part ${idx + 1}`}
                                        onClick={() =>
                                            form.setData(
                                                'parts',
                                                form.data.parts.filter(
                                                    (_, i) => i !== idx,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                )}
                            </div>
                        ))}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                form.setData('parts', [
                                    ...form.data.parts,
                                    { folio_id: String(folioId), amount: '' },
                                ])
                            }
                        >
                            <Plus />
                            Add part
                        </Button>
                    </div>
                    <Field>
                        <FieldLabel htmlFor="split_reason">Reason</FieldLabel>
                        <Input
                            id="split_reason"
                            required
                            maxLength={255}
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                        />
                        <InputError role="alert" message={form.errors.reason} />
                    </Field>
                    {Object.entries(form.errors)
                        .filter(([k]) => k !== 'reason')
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
                        disabled={!form.data.reason.trim()}
                        label="Split line"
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
