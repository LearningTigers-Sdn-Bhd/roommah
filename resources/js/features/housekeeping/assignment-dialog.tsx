import { Combobox } from '@/components/ui/combobox';
import { useId } from 'react';
import { toast } from 'sonner';
import type { EnumOption } from '@/components/app/enum-select';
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
import type { Room } from '@/features/housekeeping/room-card';
import { useJsonForm } from '@/hooks/use-json-form';
import { assign } from '@/routes/housekeeping/rooms';

export function AssignmentDialog({
    room,
    property,
    assignees,
    onClose,
}: {
    room: Room;
    property: string;
    assignees: EnumOption[];
    onClose: () => void;
}) {
    const form = useJsonForm({ assigned_to: room.assigned_to });
    const id = useId();
    const error = form.errors.assigned_to ?? form.refusal;
    const selected = String(form.data.assigned_to ?? 'unassigned');
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <DialogContent className="max-h-[92dvh] overflow-y-auto pb-0">
                <DialogHeader className="pr-5 wrap-anywhere">
                    <DialogTitle>Assign room {room.number}</DialogTitle>
                    <DialogDescription>
                        Choose a housekeeper or leave the room unassigned.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 gap-4 [&_button]:min-h-11"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing || !form.isDirty) return;
                        form.send(
                            assign({ property, room: room.room_id }),
                            () => {
                                onClose();
                                toast.success(
                                    'Assignment updated for room ' +
                                        room.number +
                                        '.',
                                );
                            },
                        );
                    }}
                >
                    <Field className="min-w-0">
                        <FieldLabel htmlFor={id}>Housekeeper</FieldLabel>
                        <Combobox
                            label="Housekeeper"
                            id={id}
                            className="w-full min-w-0"
                            disabled={form.processing}
                            aria-invalid={!!error}
                            aria-describedby={error ? id + '-error' : undefined}
                            value={selected}
                            placeholder="Search staff by name"
                            options={assignees}
                            onValueChange={(value) =>
                                form.setData(
                                    'assigned_to',
                                    value === 'unassigned'
                                        ? null
                                        : Number(value),
                                )
                            }
                        />
                        <InputError
                            role="alert"
                            id={id + '-error'}
                            message={error ?? undefined}
                        />
                    </Field>
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        onCancel={onClose}
                        label="Save"
                    />
                </form>
            </DialogContent>
        </Dialog>
    );
}
