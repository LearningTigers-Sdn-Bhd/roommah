import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import { moveCharges } from '@/actions/App/Http/Controllers/Reservations/ReservationRoutingController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Label } from '@/components/ui/label';

export function MoveChargesDialog({
    property,
    reservationId,
    currentFolioId,
    rows,
    folios,
    currency,
    decimals,
    onClose,
}: {
    property: string;
    reservationId: number;
    currentFolioId: number;
    rows: App.Data.Folio.FolioRowData[];
    folios: App.Data.Folio.FolioRailItemData[];
    currency: string;
    decimals: number;
    onClose: () => void;
}) {
    const [discard, setDiscard] = useState(false);
    const targets = folios.filter(
        (f) => f.status === 'open' && Number(f.key) !== currentFolioId,
    );
    const movable = rows.filter(
        (r) =>
            r.state === 'posted' &&
            r.lineId !== null &&
            r.actions.includes('move'),
    );

    const form = useRefusableForm({
        target_folio_id: targets[0]?.key ?? '',
        line_ids: movable.map((r) => r.lineId!),
    });

    form.transform((values) => ({
        target_folio_id: Number(values.target_folio_id),
        line_ids: values.line_ids,
    }));

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-xl">
                <DialogHeader className="pr-5">
                    <DialogTitle>Move charges to another folio</DialogTitle>
                    <DialogDescription>
                        Selected charges will be reversed here and reposted to
                        the target folio.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (form.processing) return;
                        form.send(
                            moveCharges({
                                property,
                                reservation: reservationId,
                            }),
                            onClose,
                        );
                    }}
                >
                    <Field>
                        <FieldLabel htmlFor="move_target_folio">
                            Target folio
                        </FieldLabel>
                        <EnumSelect
                            id="move_target_folio"
                            value={form.data.target_folio_id}
                            options={targets.map((f) => ({
                                value: f.key,
                                label: f.name,
                            }))}
                            onValueChange={(v) =>
                                form.setData('target_folio_id', v)
                            }
                        />
                        <InputError
                            role="alert"
                            message={form.errors.target_folio_id}
                        />
                    </Field>
                    <div className="space-y-2">
                        <span className="text-sm font-medium">
                            Charges to move ({form.data.line_ids.length})
                        </span>
                        <div className="grid max-h-56 gap-2 overflow-y-auto rounded-lg border p-3">
                            {movable.map((row) => {
                                const id = row.lineId!;
                                const checked = form.data.line_ids.includes(id);
                                return (
                                    <Label
                                        key={id}
                                        htmlFor={`move-line-${id}`}
                                        className="flex items-center justify-between gap-2 font-normal"
                                    >
                                        <span className="flex items-center gap-2">
                                            <Checkbox
                                                id={`move-line-${id}`}
                                                checked={checked}
                                                onCheckedChange={(on) =>
                                                    form.setData(
                                                        'line_ids',
                                                        on === true
                                                            ? [
                                                                  ...form.data
                                                                      .line_ids,
                                                                  id,
                                                              ]
                                                            : form.data.line_ids.filter(
                                                                  (x) =>
                                                                      x !== id,
                                                              ),
                                                    )
                                                }
                                            />
                                            <span>{row.description}</span>
                                        </span>
                                        <MoneyText
                                            amount={row.amount}
                                            currency={currency}
                                            decimals={decimals}
                                        />
                                    </Label>
                                );
                            })}
                        </div>
                    </div>
                    {Object.entries(form.errors).map(([k, msg]) => (
                        <InputError
                            key={k}
                            role="alert"
                            message={typeof msg === 'string' ? msg : undefined}
                        />
                    ))}
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        disabled={
                            !form.data.target_folio_id ||
                            form.data.line_ids.length === 0
                        }
                        label="Move charges"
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
