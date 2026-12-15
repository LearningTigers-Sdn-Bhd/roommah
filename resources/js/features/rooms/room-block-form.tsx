import { DatePicker } from '@/components/app/date-picker';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { Field, FieldLabel, FieldTitle } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { BlockUnits } from '@/features/rooms/block-units';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/rooms/room-blocks';

export type BlockOptions = {
    rooms: App.Data.Rooms.RoomBlockRoomData[];
    reasons: EnumOption<App.Enums.Rooms.RoomBlockReason>[];
    today: string;
    maxNights: number;
};
export function RoomBlockForm({
    property,
    block,
    rooms,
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
            label={block ? 'Save changes' : 'Create block'}
            form={form}
            onSave={save}
            onClose={onClose}
        >
            {!block && (
                <BlockUnits
                    rooms={rooms}
                    selected={data.room_ids}
                    bedId={data.bed_id}
                    errors={errors}
                    onChange={(room_ids, bed_id) => {
                        setData({ ...data, room_ids, bed_id });
                        form.clearErrors('room_ids', 'bed_id');
                    }}
                />
            )}
            <FormSection
                title="Blocked nights"
                description={
                    'Both nights are included. Maximum: ' +
                    maxNights +
                    ' nights.'
                }
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field>
                        <FieldTitle>First night</FieldTitle>
                        <DatePicker
                            label="First night"
                            businessDate={today}
                            disabled={block?.state === 'in_progress'}
                            value={data.starts_on}
                            onValueChange={(date) =>
                                setData({
                                    ...data,
                                    starts_on: date ?? '',
                                    ends_on:
                                        date && date > data.ends_on
                                            ? date
                                            : data.ends_on,
                                })
                            }
                        />
                        <InputError role="alert" message={errors.starts_on} />
                    </Field>
                    <Field>
                        <FieldTitle>Last night</FieldTitle>
                        <DatePicker
                            label="Last night"
                            businessDate={today}
                            value={data.ends_on}
                            onValueChange={(date) =>
                                setData('ends_on', date ?? '')
                            }
                        />
                        <InputError role="alert" message={errors.ends_on} />
                    </Field>
                </div>
            </FormSection>
            <Field>
                <FieldLabel htmlFor="reason">Reason</FieldLabel>
                <EnumSelect
                    id="reason"
                    name="reason"
                    options={reasons}
                    value={data.reason}
                    placeholder="Choose a reason"
                    aria-invalid={!!errors.reason}
                    onValueChange={(value) => setData('reason', value)}
                />
                <InputError role="alert" message={errors.reason} />
            </Field>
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
