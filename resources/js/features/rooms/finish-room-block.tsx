import { DateText } from '@/components/app/date-text';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Field, FieldLabel } from '@/components/ui/field';
import { RoomConfirmation } from '@/features/rooms/room-confirmation';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { bulkCancel, bulkEnd, cancel, end } from '@/routes/rooms/room-blocks';

export type BlockStatuses = EnumOption<
    Extract<App.Enums.Rooms.HousekeepingStatus, 'clean' | 'dirty'>
>[];

/** Cancel upcoming blocks, or end running ones. All blocks must be of the same kind. */
export function FinishRoomBlock({
    property,
    blocks,
    statuses,
    onClose,
}: {
    property: string;
    blocks: App.Data.Rooms.RoomBlockData[];
    statuses: BlockStatuses;
    onClose: () => void;
}) {
    const [block] = blocks;
    const many = blocks.length > 1;
    const ids = blocks.map((item) => item.id);
    const form = useRefusableForm({ status: '', block_ids: ids });
    const unit = many
        ? blocks.length + ' rooms or beds'
        : 'room ' +
          block.room_number +
          (block.bed_label ? ', bed ' + block.bed_label : '');
    const target = { property, roomBlock: block };

    if (block.state === 'upcoming')
        return (
            <RoomConfirmation
                title={
                    many
                        ? 'Cancel ' + blocks.length + ' blocks?'
                        : 'Cancel block for ' + unit + '?'
                }
                description={
                    many ? (
                        'None of these blocks has started. Their nights go back on sale.'
                    ) : (
                        <>
                            This removes the upcoming block from{' '}
                            <DateText value={block.starts_on} /> through{' '}
                            <DateText value={block.ends_on} />.
                        </>
                    )
                }
                label={
                    many
                        ? 'Cancel ' + blocks.length + ' blocks'
                        : 'Cancel block'
                }
                route={many ? bulkCancel(property) : cancel(target)}
                data={many ? { block_ids: ids } : undefined}
                onClose={onClose}
            />
        );

    const title = many
        ? 'End ' + blocks.length + ' blocks?'
        : 'End block for ' + unit + '?';
    const label = many ? 'End ' + blocks.length + ' blocks' : 'End block';
    const route = many ? bulkEnd(property) : end(target);

    if (blocks.every((item) => item.bed_id !== null))
        return (
            <RoomConfirmation
                title={title}
                description="This puts the beds back in service without changing the room’s housekeeping status."
                label={label}
                route={route}
                data={many ? { block_ids: ids } : undefined}
                destructive={false}
                onClose={onClose}
            />
        );
    return (
        <RoomFormDialog
            title={title}
            description="Return to service now and set the housekeeping status of whole rooms."
            label={label}
            form={form}
            onClose={onClose}
            onSave={() => form.send(route, onClose)}
        >
            <Field>
                <FieldLabel htmlFor="status">Housekeeping status</FieldLabel>
                <EnumSelect
                    id="status"
                    name="status"
                    options={statuses}
                    value={form.data.status}
                    placeholder="Choose a status"
                    aria-invalid={!!form.errors.status}
                    onValueChange={(value) => form.setData('status', value)}
                />
                <InputError role="alert" message={form.errors.status} />
            </Field>
        </RoomFormDialog>
    );
}
