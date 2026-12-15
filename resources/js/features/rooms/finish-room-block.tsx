import { DateText } from '@/components/app/date-text';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Field, FieldLabel } from '@/components/ui/field';
import { RoomConfirmation } from '@/features/rooms/room-confirmation';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { cancel, end } from '@/routes/rooms/room-blocks';

export type BlockStatuses = EnumOption<
    Extract<App.Enums.Rooms.HousekeepingStatus, 'clean' | 'dirty'>
>[];
export function FinishRoomBlock({
    property,
    block,
    statuses,
    onClose,
}: {
    property: string;
    block: App.Data.Rooms.RoomBlockData;
    statuses: BlockStatuses;
    onClose: () => void;
}) {
    const form = useRefusableForm({ status: '' });
    const target = { property, roomBlock: block };
    const unit =
        'room ' +
        block.room_number +
        (block.bed_label ? ', bed ' + block.bed_label : '');
    if (block.state === 'upcoming')
        return (
            <RoomConfirmation
                title={'Cancel block for ' + unit + '?'}
                description={
                    <>
                        This removes the upcoming block from{' '}
                        <DateText value={block.starts_on} /> through{' '}
                        <DateText value={block.ends_on} />.
                    </>
                }
                label="Cancel block"
                route={cancel(target)}
                onClose={onClose}
            />
        );
    if (block.bed_id !== null)
        return (
            <RoomConfirmation
                title={'End block for ' + unit + '?'}
                description="This puts the bed back in service without changing the room’s housekeeping status."
                label="End block"
                route={end(target)}
                destructive={false}
                onClose={onClose}
            />
        );
    return (
        <RoomFormDialog
            title={'End block for ' + unit}
            description="Return the room to service now and set its housekeeping status."
            label="End block"
            form={form}
            onClose={onClose}
            onSave={() => form.send(end(target), onClose)}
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
