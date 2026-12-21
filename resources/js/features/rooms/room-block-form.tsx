import { Ban } from 'lucide-react';
import type { EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Field, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { BlockNights } from '@/features/rooms/block-nights';
import { BlockReasons } from '@/features/rooms/block-reasons';
import { BlockUnits } from '@/features/rooms/block-units';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/rooms/room-blocks';

export type BlockOptions = {
    rooms: App.Data.Rooms.RoomBlockRoomData[];
    roomGroups: App.Data.Rooms.RoomGroupData[];
    reasons: EnumOption<App.Enums.Rooms.RoomBlockReason>[];
    today: string;
    maxNights: number;
};
export function RoomBlockForm({
    property,
    block,
    rooms,
    roomGroups,
    reasons,
    today,
    maxNights,
    onClose,
    onSaved,
}: BlockOptions & {
    property: string;
    block?: App.Data.Rooms.RoomBlockData;
    onClose: () => void;
    onSaved: () => void;
}) {
    const form = useRefusableForm({
        room_ids: [] as number[],
        bed_id: null as number | null,
        starts_on: block?.starts_on ?? today,
        ends_on: block?.ends_on ?? today,
        reason: block?.reason ?? '',
        notes: block?.notes ?? '',
    });
    const { data, setData, errors } = form;
    function save() {
        if (block)
            form.transform(({ starts_on, ends_on, reason, notes }) => ({
                starts_on,
                ends_on,
                reason,
                notes,
            }));
        form.send(
            block ? update({ property, roomBlock: block }) : store(property),
            onSaved,
        );
    }
    return (
        <RoomFormDialog
            title={block ? 'Edit block' : 'Create block'}
            description={
                block
                    ? 'Room ' +
                      block.room_number +
                      (block.bed_label
                          ? ', bed ' + block.bed_label
                          : ' · Whole room')
                    : 'Block one bed or one or more whole rooms.'
            }
            label={
                block
                    ? 'Save changes'
                    : data.room_ids.length > 1
                      ? 'Block ' + data.room_ids.length + ' rooms'
                      : 'Create block'
            }
            icon={<Ban />}
            className="sm:max-w-2xl"
            form={form}
            onSave={save}
            onClose={onClose}
        >
            {!block && (
                <BlockUnits
                    rooms={rooms}
                    roomGroups={roomGroups}
                    selected={data.room_ids}
                    bedId={data.bed_id}
                    errors={errors}
                    onChange={(room_ids, bed_id) => {
                        setData({ ...data, room_ids, bed_id });
                        form.clearErrors('room_ids', 'bed_id');
                    }}
                />
            )}
            <BlockNights
                startsOn={data.starts_on}
                endsOn={data.ends_on}
                today={today}
                maxNights={maxNights}
                startLocked={block?.state === 'in_progress'}
                errors={errors}
                onChange={(starts_on, ends_on) =>
                    setData({ ...data, starts_on, ends_on })
                }
            />
            <BlockReasons
                reasons={reasons}
                value={data.reason}
                error={errors.reason}
                onChange={(value) => setData('reason', value)}
            />
            <Field>
                <FieldLabel htmlFor="notes">
                    Notes{' '}
                    {data.reason === 'other' ? '(required)' : '(optional)'}
                </FieldLabel>
                <Textarea
                    id="notes"
                    name="notes"
                    maxLength={500}
                    required={data.reason === 'other'}
                    value={data.notes}
                    aria-invalid={!!errors.notes}
                    onChange={(event) => setData('notes', event.target.value)}
                />
                <InputError role="alert" message={errors.notes} />
            </Field>
        </RoomFormDialog>
    );
}
