import { useState } from 'react';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

export function BlockUnits({
    rooms,
    selected,
    bedId,
    errors,
    onChange,
}: {
    rooms: App.Data.Rooms.RoomBlockRoomData[];
    selected: number[];
    bedId: number | null;
    errors: Record<string, string>;
    onChange: (roomIds: number[], bedId: number | null) => void;
}) {
    const [search, setSearch] = useState('');
    const needle = search.trim().toLowerCase();
    const visible = needle
        ? rooms.filter(
              (room) =>
                  room.number.toLowerCase().includes(needle) ||
                  selected.includes(room.id),
          )
        : rooms;
    const beds =
        selected.length === 1
            ? rooms.find((room) => room.id === selected[0])?.beds
            : undefined;
    return (
        <FormSection title={'Rooms (' + selected.length + ' selected)'}>
            {rooms.length > 8 && (
                <Input
                    type="search"
                    aria-label="Search room numbers"
                    placeholder="Search room numbers"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
            )}
            <div className="grid max-h-40 grid-cols-2 gap-x-3 overflow-y-auto rounded-lg border p-2 sm:grid-cols-3">
                {visible.map((room) => (
                    <FieldLabel
                        key={room.id}
                        htmlFor={'room-' + room.id}
                        className="min-h-10 min-w-0 items-center px-1 wrap-anywhere"
                    >
                        <Checkbox
                            id={'room-' + room.id}
                            checked={selected.includes(room.id)}
                            disabled={bedId !== null && room.id !== selected[0]}
                            onCheckedChange={(checked) =>
                                onChange(
                                    checked
                                        ? [...selected, room.id]
                                        : selected.filter(
                                              (id) => id !== room.id,
                                          ),
                                    null,
                                )
                            }
                        />
                        {room.number}
                    </FieldLabel>
                ))}
                {!visible.length && (
                    <p className="col-span-full text-sm text-muted-foreground">
                        No matching rooms
                    </p>
                )}
            </div>
            {Object.entries(errors).map(
                ([key, message]) =>
                    (key === 'room_ids' || key.startsWith('room_ids.')) && (
                        <InputError role="alert" key={key} message={message} />
                    ),
            )}
            {!!beds?.length && (
                <Field>
                    <FieldLabel htmlFor="bed_id">Room or bed</FieldLabel>
                    <EnumSelect
                        id="bed_id"
                        name="bed_id"
                        value={String(bedId ?? 'room')}
                        options={[
                            { value: 'room', label: 'Whole room' },
                            ...beds.map((bed) => ({
                                value: String(bed.id),
                                label: 'Bed ' + bed.label,
                            })),
                        ]}
                        aria-invalid={!!errors.bed_id}
                        onValueChange={(id) =>
                            onChange(
                                selected,
                                id === 'room' ? null : Number(id),
                            )
                        }
                    />
                </Field>
            )}
            <InputError role="alert" message={errors.bed_id} />
        </FormSection>
    );
}
