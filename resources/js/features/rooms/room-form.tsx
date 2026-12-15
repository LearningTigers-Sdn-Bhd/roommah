import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/rooms/rooms';

export function RoomForm({
    property,
    room,
    roomTypes,
    groups,
    hasBeds,
    onClose,
}: {
    property: string;
    room?: App.Data.Rooms.RoomData;
    roomTypes: App.Data.Rooms.RoomTypeData[];
    groups: App.Data.Rooms.RoomGroupData[];
    hasBeds: boolean;
    onClose: () => void;
}) {
    const form = useRefusableForm({
        number: room?.number ?? '',
        print_label: room?.print_label ?? '',
        room_type_id: room?.room_type_id ?? null,
        room_group_id: room?.room_group_id ?? null,
    });
    const { data, setData, errors } = form;
    const options = roomTypes.filter(
        (type) =>
            type.id === room?.room_type_id ||
            (!type.archived && (!hasBeds || type.sell_unit === 'bed')),
    );
    return (
        <RoomFormDialog
            title={room ? 'Edit room ' + room.number : 'Create room'}
            description={
                hasBeds
                    ? 'Rooms with beds can only move to a shared dorm type.'
                    : 'Choose the room type and an optional group.'
            }
            label={room ? 'Save changes' : 'Create room'}
            form={form}
            onClose={onClose}
            onSave={() =>
                form.send(
                    room ? update({ property, room }) : store(property),
                    onClose,
                )
            }
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field>
                    <FieldLabel htmlFor="number">Room number</FieldLabel>
                    <Input
                        id="number"
                        name="number"
                        required
                        maxLength={30}
                        value={data.number}
                        aria-invalid={!!errors.number}
                        onChange={(event) =>
                            setData('number', event.target.value)
                        }
                    />
                    <InputError role="alert" message={errors.number} />
                </Field>
                <Field>
                    <FieldLabel htmlFor="print_label">
                        Print label (optional)
                    </FieldLabel>
                    <Input
                        id="print_label"
                        name="print_label"
                        maxLength={12}
                        value={data.print_label}
                        aria-invalid={!!errors.print_label}
                        onChange={(event) =>
                            setData('print_label', event.target.value)
                        }
                    />
                    <InputError role="alert" message={errors.print_label} />
                </Field>
            </div>
            <Field className="min-w-0">
                <FieldLabel htmlFor="room_type_id">Room type</FieldLabel>
                <EnumSelect
                    id="room_type_id"
                    name="room_type_id"
                    placeholder="Choose a room type"
                    options={options.map((type) => ({
                        value: String(type.id),
                        label: type.name + (type.archived ? ' (archived)' : ''),
                    }))}
                    value={String(data.room_type_id ?? '')}
                    aria-invalid={!!errors.room_type_id}
                    onValueChange={(id) => setData('room_type_id', Number(id))}
                />
                <InputError role="alert" message={errors.room_type_id} />
            </Field>
            <Field className="min-w-0">
                <FieldLabel htmlFor="room_group_id">
                    Room group (optional)
                </FieldLabel>
                <EnumSelect
                    id="room_group_id"
                    name="room_group_id"
                    options={[
                        { value: 'none', label: 'Ungrouped' },
                        ...groups.map((group) => ({
                            value: String(group.id),
                            label: group.name,
                        })),
                    ]}
                    disabled={!groups.length}
                    value={String(data.room_group_id ?? 'none')}
                    aria-invalid={!!errors.room_group_id}
                    onValueChange={(id) =>
                        setData(
                            'room_group_id',
                            id === 'none' ? null : Number(id),
                        )
                    }
                />
                <InputError role="alert" message={errors.room_group_id} />
            </Field>
        </RoomFormDialog>
    );
}
