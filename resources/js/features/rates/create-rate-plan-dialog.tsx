import { SelectBox } from '@/components/app/select-box';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import { store } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { EnumChoice } from '@/features/rates/rate-plan-types';

export function CreateRatePlanDialog({
    property,
    pricingBases,
    roomTypes,
    onClose,
}: {
    property: string;
    pricingBases: EnumChoice[];
    roomTypes: { id: number; name: string; sellUnit: string }[];
    onClose: () => void;
}) {
    const [discard, setDiscard] = useState(false);
    const form = useRefusableForm({
        name: '',
        pricing_basis: pricingBases[0]?.value ?? 'per_room',
        fixed_nights: '1',
        package_unit: 'per_guest',
        day_use_min_hours: '3',
        day_use_max_hours: '6',
        room_type_ids: [] as number[],
    });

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
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-lg">
                <DialogHeader className="pr-5">
                    <DialogTitle>Create rate plan</DialogTitle>
                    <DialogDescription>
                        Set the plan name, pricing basis, and eligible room
                        types.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (form.processing) return;
                        form.send(store(property), onClose);
                    }}
                >
                    <Field>
                        <FieldLabel htmlFor="rp_name">Name</FieldLabel>
                        <Input
                            id="rp_name"
                            required
                            maxLength={100}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                        <InputError role="alert" message={form.errors.name} />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="rp_basis">
                            Pricing basis
                        </FieldLabel>
                        <EnumSelect
                            id="rp_basis"
                            value={form.data.pricing_basis}
                            options={pricingBases}
                            onValueChange={(v) =>
                                form.setData('pricing_basis', v)
                            }
                        />
                        <InputError
                            role="alert"
                            message={form.errors.pricing_basis}
                        />
                    </Field>
                    {form.data.pricing_basis === 'package' && (
                        <>
                            <label>
                                Fixed nights (0 for day tours)
                                <Input
                                    type="number"
                                    min="0"
                                    max="30"
                                    value={form.data.fixed_nights}
                                    onChange={(e) =>
                                        form.setData({
                                            ...form.data,
                                            fixed_nights: e.target.value,
                                            room_type_ids:
                                                e.target.value === '0'
                                                    ? []
                                                    : form.data.room_type_ids,
                                        })
                                    }
                                />
                            </label>
                            <InputError message={form.errors.fixed_nights} />
                            <label>
                                Package price per
                                <SelectBox
                                    className="block w-full rounded border bg-background p-2"
                                    value={form.data.package_unit}
                                    onChange={(e) =>
                                        form.setData(
                                            'package_unit',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="per_guest">Guest</option>
                                    <option value="per_room">Room</option>
                                </SelectBox>
                            </label>
                            <InputError message={form.errors.package_unit} />
                        </>
                    )}
                    {form.data.pricing_basis === 'day_use' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="du_min">
                                    Min hours
                                </FieldLabel>
                                <Input
                                    id="du_min"
                                    type="number"
                                    min={1}
                                    max={24}
                                    value={form.data.day_use_min_hours}
                                    onChange={(e) =>
                                        form.setData(
                                            'day_use_min_hours',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="du_max">
                                    Max hours
                                </FieldLabel>
                                <Input
                                    id="du_max"
                                    type="number"
                                    min={1}
                                    max={24}
                                    value={form.data.day_use_max_hours}
                                    onChange={(e) =>
                                        form.setData(
                                            'day_use_max_hours',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                    )}
                    {!(
                        form.data.pricing_basis === 'package' &&
                        form.data.fixed_nights === '0'
                    ) &&
                        roomTypes.length > 0 && (
                            <div className="space-y-2">
                                <span className="text-sm font-medium">
                                    Room types
                                </span>
                                <div className="grid max-h-40 gap-2 overflow-y-auto rounded-lg border p-3">
                                    {roomTypes.map((rt) => {
                                        const checked =
                                            form.data.room_type_ids.includes(
                                                rt.id,
                                            );
                                        return (
                                            <Label
                                                key={rt.id}
                                                htmlFor={`create-rt-${rt.id}`}
                                                className="flex items-center gap-2 font-normal"
                                            >
                                                <Checkbox
                                                    id={`create-rt-${rt.id}`}
                                                    checked={checked}
                                                    onCheckedChange={(on) =>
                                                        form.setData(
                                                            'room_type_ids',
                                                            on === true
                                                                ? [
                                                                      ...form
                                                                          .data
                                                                          .room_type_ids,
                                                                      rt.id,
                                                                  ]
                                                                : form.data.room_type_ids.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          rt.id,
                                                                  ),
                                                        )
                                                    }
                                                />
                                                {rt.name}
                                            </Label>
                                        );
                                    })}
                                </div>
                                <InputError
                                    role="alert"
                                    message={form.errors.room_type_ids}
                                />
                            </div>
                        )}
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.data.name.trim()}
                        label="Create rate plan"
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
