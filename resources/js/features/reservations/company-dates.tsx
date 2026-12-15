import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { OfficeField, type FieldSpec } from '@/components/app/office-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Detail } from '@/features/reservations/detail-access';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { dates } from '@/routes/reservations';
export function CompanyDates({ detail }: { detail: Detail }) {
    const [open, setOpen] = useState(false);
    const units = detail.page.units.filter(
        (u) =>
            u.stayType !== 'day_use' &&
            ['confirmed', 'checked_in'].includes(u.status),
    );
    const form = useRefusableForm({
        unit_ids: [] as number[],
        arrival_date: '',
        departure_date: '',
        credit_override_reason: '',
        restriction_override_reason: '',
    });
    if (!units.length) return null;
    const fields: FieldSpec[] = [
        {
            name: 'arrival_date',
            label: 'Arrival (blank keeps existing dates)',
            type: 'date',
        },
        {
            name: 'departure_date',
            label: 'New departure',
            type: 'date',
            required: true,
        },
    ];
    if (detail.override)
        fields.push({
            name: 'restriction_override_reason',
            label: 'Restriction override reason',
            maxLength: 500,
        });
    if (detail.credit)
        fields.push({
            name: 'credit_override_reason',
            label: 'Credit override reason if exceeding limit',
            maxLength: 500,
        });
    return (
        <Dialog
            open={open}
            onOpenChange={(v) => {
                if (!form.processing) setOpen(v);
            }}
        >
            <DialogTrigger asChild>
                <Button className="justify-self-start" variant="outline">
                    Change company stay dates
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Company stay dates</DialogTitle>
                    <DialogDescription>
                        Choose one or more units. New nights are priced by the
                        property. In-house stays cannot be shortened here.
                    </DialogDescription>
                </DialogHeader>
                {units.map((u) => (
                    <label key={u.id} className="text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.unit_ids.includes(u.id)}
                            onChange={(e) =>
                                form.setData(
                                    'unit_ids',
                                    e.target.checked
                                        ? [...form.data.unit_ids, u.id]
                                        : form.data.unit_ids.filter(
                                              (id) => id !== u.id,
                                          ),
                                )
                            }
                        />{' '}
                        #{u.id} {u.assignedLabel ?? u.roomTypeName} ·{' '}
                        <DateText value={u.arrivalDate} /> –{' '}
                        <DateText value={u.departureDate} />
                    </label>
                ))}
                {fields.map((f) => {
                    const key = f.name as Exclude<
                        keyof typeof form.data,
                        'unit_ids'
                    >;
                    return (
                        <OfficeField
                            key={key}
                            field={f}
                            value={form.data[key]}
                            error={form.errors[key]}
                            change={(v) => form.setData(key, String(v))}
                        />
                    );
                })}
                <InputError
                    message={
                        form.refusal || Object.values(form.errors).join(' ')
                    }
                    role="alert"
                />
                <ConfirmButton
                    title="Change company stay dates?"
                    description="This can change charges, assignments and company exposure. Any credit override is logged."
                    confirmLabel="Change dates"
                    disabled={
                        form.processing ||
                        !form.data.unit_ids.length ||
                        !form.data.departure_date
                    }
                    onConfirm={() =>
                        form.send(dates(detail.params), () => {
                            form.reset();
                            setOpen(false);
                        })
                    }
                >
                    Change dates
                </ConfirmButton>
            </DialogContent>
        </Dialog>
    );
}
