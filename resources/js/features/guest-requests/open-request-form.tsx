import { useState } from 'react';
import { toast } from 'sonner';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel, FieldTitle } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { kinds } from '@/features/guest-requests/request-kinds';
import { PastStayPicker } from '@/features/guest-requests/past-stay-picker';
import type { GuestRequest } from '@/features/guest-requests/request-table';
import { useJsonForm } from '@/hooks/use-json-form';
import { usePermissions } from '@/hooks/use-permissions';
import { store } from '@/routes/guest-requests';

type StaffSource = Exclude<GuestRequest['source'], 'concierge'>;
type Target = 'room' | 'current' | 'past';
const targets: EnumOption<Target>[] = [
    { value: 'room', label: 'Room only' },
    { value: 'current', label: 'Checked-in stay' },
    { value: 'past', label: 'Checked-out stay' },
];

export function OpenRequestForm({
    property,
    types,
    sources,
    rooms,
    stays,
    matchedStays,
    initialStay,
    onClose,
}: {
    property: string;
    types: EnumOption<GuestRequest['type']>[];
    sources: EnumOption<StaffSource>[];
    rooms: EnumOption[];
    stays: EnumOption[];
    matchedStays?: EnumOption[];
    /** Preselects a checked-in stay, for a request opened from a guest chat. */
    initialStay?: string;
    onClose: () => void;
}) {
    const { can } = usePermissions();
    const form = useJsonForm<{
        type: GuestRequest['type'];
        source: StaffSource;
        room_id: string | null;
        reservation_unit_id: string | null;
        details: string;
    }>({
        type: types[0].value,
        source:
            (initialStay &&
                sources.find(({ value }) => value === 'message')?.value) ||
            sources[0].value,
        room_id: null,
        reservation_unit_id: initialStay ?? null,
        details: '',
    });
    const { data, setData, errors, processing } = form;
    const [discard, setDiscard] = useState(false);
    const [target, setTarget] = useState<Target>(
        initialStay ? 'current' : 'room',
    );
    function close() {
        if (processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }
    const chooseType = (type: GuestRequest['type']) => {
        if (target === 'past' && type !== 'complaint' && type !== 'other') {
            setTarget('current');
            setData({
                ...data,
                type,
                reservation_unit_id: null,
            });
        } else setData('type', type);
    };
    const allowPast = data.type === 'complaint' || data.type === 'other';
    const targetKey = target === 'room' ? 'room_id' : 'reservation_unit_id';
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 overflow-y-auto pb-0">
                <DialogHeader>
                    <DialogTitle>New request</DialogTitle>
                    <DialogDescription>
                        Link the request to a room or stay. Keep contact details
                        and payments out of staff notes.
                    </DialogDescription>
                </DialogHeader>
                <fieldset className="grid gap-2" disabled={processing}>
                    <legend className="mb-2 text-sm font-medium">
                        What is it about?
                    </legend>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {types.map(({ value, label }) => {
                            const { icon: Icon } = kinds[value];
                            return (
                                <label
                                    key={value}
                                    className="flex cursor-pointer flex-col items-center gap-2 rounded-xl border p-3 text-center text-sm has-checked:border-primary has-checked:bg-primary/5 has-checked:ring-1 has-checked:ring-primary has-focus-visible:outline-2 has-focus-visible:outline-ring"
                                >
                                    <input
                                        type="radio"
                                        name="type"
                                        value={value}
                                        checked={data.type === value}
                                        onChange={() => chooseType(value)}
                                        className="sr-only"
                                    />
                                    <Icon aria-hidden className="size-5" />
                                    {label}
                                </label>
                            );
                        })}
                    </div>
                    <InputError role="alert" message={errors.type} />
                </fieldset>
                <div className="grid min-w-0 gap-4">
                    <Field>
                        <FieldLabel htmlFor="source">Source</FieldLabel>
                        <EnumSelect
                            id="source"
                            name="source"
                            value={data.source}
                            options={sources}
                            disabled={processing}
                            aria-invalid={!!errors.source}
                            onValueChange={(source) =>
                                setData('source', source)
                            }
                        />
                        <InputError role="alert" message={errors.source} />
                    </Field>
                </div>
                {can('reservations.view') && (
                    <Field>
                        <FieldLabel htmlFor="target">Link to</FieldLabel>
                        <EnumSelect
                            id="target"
                            value={target}
                            disabled={processing}
                            options={
                                allowPast
                                    ? targets
                                    : targets.filter(
                                          ({ value }) => value !== 'past',
                                      )
                            }
                            onValueChange={(next) => {
                                setTarget(next);
                                form.resetAndClearErrors(
                                    'room_id',
                                    'reservation_unit_id',
                                );
                            }}
                        />
                    </Field>
                )}
                <Field className="min-w-0">
                    {target === 'past' ? (
                        <PastStayPicker
                            property={property}
                            stays={matchedStays ?? []}
                            value={data.reservation_unit_id}
                            onChange={(value) =>
                                setData('reservation_unit_id', value)
                            }
                            disabled={processing}
                        />
                    ) : (
                        <>
                            <FieldTitle>
                                {target === 'room' ? 'Room' : 'Stay'}
                            </FieldTitle>
                            <Combobox
                                label={target === 'room' ? 'Room' : 'Stay'}
                                options={target === 'room' ? rooms : stays}
                                value={data[targetKey] ?? ''}
                                placeholder={
                                    target === 'room'
                                        ? 'Choose a room'
                                        : 'Find a room or reservation'
                                }
                                onValueChange={(value) =>
                                    setData(targetKey, value)
                                }
                                disabled={processing}
                            />
                        </>
                    )}
                    <InputError role="alert" message={errors.room_id} />
                    <InputError
                        role="alert"
                        message={errors.reservation_unit_id}
                    />
                </Field>
                <form
                    className="grid min-w-0 gap-4"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.send(store(property), () => {
                            toast.success('Request opened.');
                            onClose();
                        });
                    }}
                >
                    <Field>
                        <FieldLabel htmlFor="details">Details</FieldLabel>
                        <Textarea
                            required
                            name="details"
                            id="details"
                            maxLength={1000}
                            rows={4}
                            disabled={processing}
                            value={data.details}
                            aria-invalid={!!errors.details}
                            aria-describedby={
                                errors.details ? 'details-error' : undefined
                            }
                            onChange={(event) =>
                                setData('details', event.target.value)
                            }
                        />
                        <InputError
                            role="alert"
                            id="details-error"
                            message={errors.details}
                        />
                    </Field>
                    <InputError
                        role="alert"
                        message={form.refusal ?? undefined}
                    />
                    <SaveBar
                        label="Open request"
                        onCancel={close}
                        processing={processing}
                        disabled={!data[targetKey]}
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
