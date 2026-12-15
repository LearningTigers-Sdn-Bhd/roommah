import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { OfficeField, type FieldSpec } from '@/components/app/office-field';
import { RowErrors } from '@/components/app/row-errors';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Cost, Costs } from '@/features/finance/property-costs/types';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { options } from '@/lib/options';
import { store, update } from '@/routes/finance/property-costs';
export function CostDialog({
    data,
    property,
    cost,
}: {
    data: Omit<Costs, 'costs' | 'canManage'>;
    property: string;
    cost?: Cost;
}) {
    const [open, setOpen] = useState(false);
    const form = useRefusableForm({
        name: cost?.name ?? '',
        category: cost?.category ?? '',
        amount: cost?.amount ?? '',
        recurrence: cost?.recurrence ?? 'once',
        starts_on: cost?.startsOn.slice(0, 7) ?? data.month ?? '',
        ends_on: cost?.endsOn?.slice(0, 7) ?? '',
        scope: cost?.scope ?? 'all_units',
        room_ids: cost?.roomIds ?? [],
        allocation: cost?.allocation ?? 'equally',
        notes: cost?.notes ?? '',
    });
    const d = form.data;
    const fields: FieldSpec[] = [
        { name: 'name', label: 'Cost name', maxLength: 120, required: true },
        {
            name: 'category',
            label: 'Category',
            options: { '': 'Choose category', ...options(data.categories) },
            required: true,
        },
        { name: 'amount', type: 'money', label: 'Amount', required: true },
        {
            name: 'recurrence',
            label: 'Frequency',
            options: options(data.recurrences),
        },
        {
            name: 'starts_on',
            type: 'month',
            label: 'First month',
            required: true,
        },
        { name: 'ends_on', type: 'month', label: 'Last month' },
        {
            name: 'allocation',
            label: 'Allocation',
            options: options(data.allocations),
        },
        { name: 'scope', label: 'Applies to', options: options(data.scopes) },
        { name: 'notes', label: 'Notes', type: 'textarea', maxLength: 300 },
    ];
    const rooms = [
        ...data.rooms,
        ...(cost?.roomIds.flatMap((id, i) =>
            data.rooms.some((r) => r.id === id)
                ? []
                : [
                      {
                          id,
                          number: cost.roomNumbers[i],
                          roomTypeName: 'Inactive',
                      },
                  ],
        ) ?? []),
    ];
    return (
        <Dialog
            open={open}
            onOpenChange={(v) => {
                if (!form.processing) setOpen(v);
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    {cost ? 'Edit' : 'Add cost'}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{cost ? 'Edit cost' : 'Add cost'}</DialogTitle>
                    <DialogDescription>
                        Costs apply to whole months.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-3 sm:grid-cols-2">
                    {fields
                        .filter(
                            (f) =>
                                f.name !== 'ends_on' ||
                                d.recurrence === 'monthly',
                        )
                        .map((f) => {
                            const key = f.name as Exclude<
                                keyof typeof d,
                                'room_ids'
                            >;
                            return (
                                <OfficeField
                                    field={f}
                                    key={key}
                                    value={d[key]}
                                    error={form.errors[key]}
                                    change={(v) =>
                                        form.setData({
                                            ...d,
                                            [key]: v,
                                            ...(key === 'scope' &&
                                            v === 'all_units'
                                                ? { room_ids: [] }
                                                : {}),
                                            ...(key === 'recurrence' &&
                                            v === 'once'
                                                ? { ends_on: '' }
                                                : {}),
                                        })
                                    }
                                />
                            );
                        })}
                </div>
                {d.scope === 'chosen_units' && (
                    <fieldset className="grid max-h-48 gap-2 overflow-auto text-sm">
                        <legend>Units</legend>
                        {!rooms.length && <p>Add active whole rooms first.</p>}
                        {rooms.map((r) => (
                            <label key={r.id}>
                                <input
                                    type="checkbox"
                                    checked={d.room_ids.includes(r.id)}
                                    onChange={(e) =>
                                        form.setData(
                                            'room_ids',
                                            e.target.checked
                                                ? [...d.room_ids, r.id]
                                                : d.room_ids.filter(
                                                      (id) => id !== r.id,
                                                  ),
                                        )
                                    }
                                />{' '}
                                {r.number} · {r.roomTypeName}
                            </label>
                        ))}
                        <RowErrors row="room_ids" errors={form.errors} />
                    </fieldset>
                )}
                <InputError message={form.refusal} />
                <ConfirmButton
                    title="Save property cost?"
                    description="This affects current calculations. Issued statements stay frozen until reissued."
                    confirmLabel="Save"
                    disabled={form.processing}
                    onConfirm={() =>
                        form.send(
                            cost
                                ? update([property, cost.id])
                                : store(property),
                            () => {
                                setOpen(false);
                                if (!cost) form.reset();
                            },
                        )
                    }
                >
                    Save cost
                </ConfirmButton>
            </DialogContent>
        </Dialog>
    );
}
