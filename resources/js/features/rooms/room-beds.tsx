import { Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/app/input-error';
import { StatusBadge } from '@/components/app/status-badge';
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
import { InventoryArchiveDialog } from '@/features/rooms/inventory-archive-dialog';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/rooms/rooms/beds';

type Bed = App.Data.Rooms.BedData;
type Props = {
    property: string;
    room: App.Data.Rooms.RoomData;
    onClose: () => void;
};
function BedForm({ property, room, bed, onClose }: Props & { bed?: Bed }) {
    const form = useRefusableForm({ label: bed?.label ?? '' });
    return (
        <RoomFormDialog
            title={bed ? 'Edit bed ' + bed.label : 'Add bed'}
            description={'Use a unique label in room ' + room.number + '.'}
            label={bed ? 'Save changes' : 'Add bed'}
            form={form}
            onClose={onClose}
            onSave={() =>
                form.send(
                    bed
                        ? update({ property, room, bed })
                        : store({ property, room }),
                    onClose,
                )
            }
        >
            <Field>
                <FieldLabel htmlFor="label">Bed label</FieldLabel>
                <Input
                    id="label"
                    name="label"
                    required
                    maxLength={30}
                    value={form.data.label}
                    aria-invalid={!!form.errors.label}
                    onChange={(event) =>
                        form.setData('label', event.target.value)
                    }
                />
                <InputError role="alert" message={form.errors.label} />
            </Field>
        </RoomFormDialog>
    );
}
export function RoomBeds({
    property,
    room,
    beds,
    editable,
    onClose,
}: Props & { beds: Bed[]; editable: boolean }) {
    const [dialog, setDialog] = useState<
        { mode: 'edit'; bed?: Bed } | { mode: 'archive'; bed: Bed } | null
    >(null);
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
        >
            <DialogContent className="max-h-[92dvh] grid-cols-1 overflow-y-auto">
                <DialogHeader className="pr-4 wrap-anywhere">
                    <DialogTitle>Beds in room {room.number}</DialogTitle>
                    <DialogDescription>
                        {beds.length
                            ? 'Active and archived beds in this room.'
                            : 'No beds in this room yet.'}
                    </DialogDescription>
                </DialogHeader>
                {editable && (
                    <Button
                        className="w-fit"
                        onClick={() => setDialog({ mode: 'edit' })}
                    >
                        <Plus />
                        Add bed
                    </Button>
                )}
                <ul className="divide-y">
                    {beds.map((bed) => (
                        <li
                            key={bed.id}
                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                        >
                            <span className="text-sm font-medium wrap-anywhere">
                                {bed.label}{' '}
                                {bed.archived && (
                                    <StatusBadge>Archived</StatusBadge>
                                )}
                            </span>
                            {editable && (
                                <div className="flex gap-1">
                                    {!bed.archived && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={'Edit bed ' + bed.label}
                                            onClick={() =>
                                                setDialog({ mode: 'edit', bed })
                                            }
                                        >
                                            Edit
                                        </Button>
                                    )}
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        aria-label={
                                            (bed.archived
                                                ? 'Restore bed '
                                                : 'Archive bed ') + bed.label
                                        }
                                        onClick={() =>
                                            setDialog({ mode: 'archive', bed })
                                        }
                                    >
                                        {bed.archived ? 'Restore' : 'Archive'}
                                    </Button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
                {editable && dialog?.mode === 'edit' && (
                    <BedForm
                        property={property}
                        room={room}
                        bed={dialog.bed}
                        onClose={() => setDialog(null)}
                    />
                )}
                {editable && dialog?.mode === 'archive' && (
                    <InventoryArchiveDialog
                        property={property}
                        target={{ room, bed: dialog.bed }}
                        onClose={() => setDialog(null)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
