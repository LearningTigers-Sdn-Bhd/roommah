import { useState } from 'react';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

type Room = App.Data.Rooms.RoomBlockRoomData;

export function BlockUnits({
    rooms,
    roomGroups,
    selected,
    bedId,
    errors,
    onChange,
}: {
    rooms: Room[];
    roomGroups: App.Data.Rooms.RoomGroupData[];
    selected: number[];
    bedId: number | null;
    errors: Record<string, string>;
    onChange: (roomIds: number[], bedId: number | null) => void;
}) {
    const [search, setSearch] = useState('');
    const needle = search.trim().toLowerCase();
    const visible = rooms.filter(
        (room) =>
            !needle ||
            selected.includes(room.id) ||
            room.number.toLowerCase().includes(needle) ||
            room.room_type_name.toLowerCase().includes(needle),
    );
    const sections = [
        ...roomGroups.map((group) => ({
            name: group.name,
            rooms: visible.filter((room) => room.room_group_id === group.id),
        })),
        {
            name: roomGroups.length ? 'Ungrouped' : 'All rooms',
            rooms: visible.filter(
                (room) =>
                    !roomGroups.some(
                        (group) => group.id === room.room_group_id,
                    ),
            ),
        },
    ].filter((section) => section.rooms.length);
    const beds =
        selected.length === 1
            ? rooms.find((room) => room.id === selected[0])?.beds
            : undefined;
    function toggle(ids: number[], on: boolean) {
        const rest = selected.filter((id) => !ids.includes(id));
        onChange(on ? [...rest, ...ids] : rest, null);
    }
    return (
        <FormSection title={'Rooms (' + selected.length + ' selected)'}>
            <div className="flex gap-2">
                <Input
                    type="search"
                    aria-label="Search rooms"
                    placeholder="Search room number or type"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={!selected.length}
                    onClick={() => onChange([], null)}
                >
                    Clear
                </Button>
            </div>
            <div className="max-h-60 divide-y overflow-y-auto rounded-xl border px-3">
                {sections.map((section) => {
                    const ids = section.rooms.map((room) => room.id);
                    const all = ids.every((id) => selected.includes(id));
                    const types = new Set(
                        section.rooms.map((room) => room.room_type_name),
                    );
                    return (
                        <div
                            key={section.name}
                            role="group"
                            aria-label={section.name}
                            className="grid gap-2 py-3 sm:grid-cols-[7rem_minmax(0,1fr)_auto] sm:items-start"
                        >
                            <div className="min-w-0 wrap-anywhere">
                                <p className="text-sm font-medium">
                                    {section.name}
                                </p>
                                {types.size === 1 && (
                                    <p className="text-xs text-muted-foreground">
                                        {[...types][0]}
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                {section.rooms.map((room) => {
                                    const on = selected.includes(room.id);
                                    return (
                                        <Button
                                            key={room.id}
                                            type="button"
                                            variant={on ? 'default' : 'outline'}
                                            aria-pressed={on}
                                            aria-label={
                                                'Room ' +
                                                room.number +
                                                ', ' +
                                                room.room_type_name
                                            }
                                            title={room.room_type_name}
                                            className="h-9 min-w-14 tabular-nums"
                                            disabled={
                                                bedId !== null &&
                                                room.id !== selected[0]
                                            }
                                            onClick={() =>
                                                toggle([room.id], !on)
                                            }
                                        >
                                            {room.number}
                                        </Button>
                                    );
                                })}
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-9 justify-self-end text-xs"
                                aria-label={
                                    (all
                                        ? 'Unselect all in '
                                        : 'Select all in ') + section.name
                                }
                                disabled={bedId !== null}
                                onClick={() => toggle(ids, !all)}
                            >
                                {all ? 'None' : 'All'}
                            </Button>
                        </div>
                    );
                })}
                {!sections.length && (
                    <p className="py-3 text-sm text-muted-foreground">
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
