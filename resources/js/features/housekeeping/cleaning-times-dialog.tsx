import { Clock3, Trash2 } from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { DatePicker } from '@/components/app/date-picker';
import { ConfirmButton } from '@/components/app/confirm-button';
import { toast } from 'sonner';
import { Combobox } from '@/components/ui/combobox';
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
import { Input } from '@/components/ui/input';
import type { CleaningRoom } from '@/features/housekeeping/cleaning-cell';
import { useJsonForm } from '@/hooks/use-json-form';
import { destroy, store, update } from '@/routes/housekeeping/rooms/cleanings';

/** Correct, add or remove the cleaning times of a room. */
export function CleaningTimesDialog({
    property,
    roomId,
    roomNumber,
    date,
    cleaning,
    staff,
    onClose,
}: CleaningRoom & { onClose: () => void }) {
    const form = useJsonForm({
        housekeeper_id: cleaning ? String(cleaning.housekeeperId) : '',
        out_date: cleaning?.outDate ?? cleaning?.date ?? date,
        in_time: cleaning?.inTime ?? '',
        out_time: cleaning?.outTime ?? '',
    });
    const day = cleaning?.date ?? date;
    const args = { property, room: roomId };
    const errors = form.errors as Record<string, string | undefined>;

    function saved(message: string) {
        onClose();
        toast.success(message + ' for room ' + roomNumber + '.');
    }

    function submit() {
        form.send(
            cleaning
                ? update({ ...args, roomCleaning: cleaning.id })
                : store(args),
            () => saved(cleaning ? 'Cleaning times updated' : 'Cleaning added'),
            {
                housekeeper_id: Number(form.data.housekeeper_id),
                started_at: day + ' ' + form.data.in_time,
                finished_at: form.data.out_time
                    ? form.data.out_date + ' ' + form.data.out_time
                    : null,
            },
        );
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => !open && !form.processing && onClose()}
        >
            <DialogContent className="max-h-[92dvh] overflow-y-auto pb-0">
                <DialogHeader icon={<Clock3 />}>
                    <DialogTitle>
                        Cleaning times · Room {roomNumber}
                    </DialogTitle>
                    <DialogDescription>
                        Started on <DateText value={day} /> · Leave the finish
                        time blank while cleaning is in progress. Changes are
                        logged.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    <Field>
                        <FieldLabel htmlFor="cleaning-who">
                            Housekeeper
                        </FieldLabel>
                        <Combobox
                            label="Housekeeper"
                            className="w-full"
                            disabled={form.processing}
                            id="cleaning-who"
                            options={staff}
                            value={form.data.housekeeper_id}
                            placeholder="Search staff by name"
                            onValueChange={(value) =>
                                form.setData('housekeeper_id', value)
                            }
                        />
                        <InputError message={errors.housekeeper_id} />
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field>
                            <FieldLabel htmlFor="cleaning-in">
                                Start time
                            </FieldLabel>
                            <Input
                                id="cleaning-in"
                                type="time"
                                required
                                value={form.data.in_time}
                                onChange={(event) =>
                                    form.setData('in_time', event.target.value)
                                }
                            />
                            <InputError message={errors.started_at} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="cleaning-out">
                                Finish time
                            </FieldLabel>
                            <Input
                                id="cleaning-out"
                                type="time"
                                value={form.data.out_time}
                                onChange={(event) =>
                                    form.setData('out_time', event.target.value)
                                }
                            />
                            <InputError message={errors.finished_at} />
                        </Field>
                    </div>
                    {form.data.out_time && (
                        <Field>
                            <FieldLabel>Finish date</FieldLabel>
                            <DatePicker
                                label="Finish date"
                                value={form.data.out_date}
                                businessDate={date}
                                minimum={day}
                                disabled={form.processing}
                                className="w-full justify-start"
                                onValueChange={(value) => {
                                    if (value) form.setData('out_date', value);
                                }}
                            />
                        </Field>
                    )}
                    <InputError role="alert" message={form.refusal} />
                    {cleaning && (
                        <ConfirmButton
                            title={
                                'Remove cleaning for room ' + roomNumber + '?'
                            }
                            description={
                                cleaning.housekeeper +
                                ' · ' +
                                day +
                                ' · ' +
                                cleaning.inTime +
                                '. This removes the record and keeps the room status.'
                            }
                            confirmLabel="Remove cleaning"
                            variant="ghost"
                            size="sm"
                            className="justify-self-start text-destructive hover:text-destructive"
                            disabled={form.processing}
                            onConfirm={() =>
                                form.send(
                                    destroy({
                                        ...args,
                                        roomCleaning: cleaning.id,
                                    }),
                                    () => saved('Cleaning removed'),
                                    {},
                                )
                            }
                        >
                            <Trash2 /> Remove cleaning
                        </ConfirmButton>
                    )}
                    <SaveBar
                        processing={form.processing}
                        disabled={
                            !form.data.housekeeper_id || !form.data.in_time
                        }
                        onCancel={onClose}
                        label={cleaning ? 'Save changes' : 'Add cleaning'}
                    />
                </form>
            </DialogContent>
        </Dialog>
    );
}
