import { RoomActionsDialog } from './room-actions-dialog';
import { addDays, format, parseISO } from 'date-fns';
import {
    ChevronLeft,
    ChevronRight,
    Search,
    BedDouble,
    Layers,
    List,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import type {
    StayViewRoom as Room,
    StayViewStay as Stay,
    StayViewBlock as Block,
    StayViewWindow,
} from './front-desk-types';
export type BoardProps = {
    window: StayViewWindow;
    rooms: Room[];
    stays: Stay[];
    blocks: Block[];
    groupingOptions: EnumOption[];
    statusOptions: EnumOption[];
    blockReasons: EnumOption[];
    permissions: {
        can_view_reservations: boolean;
        can_manage_reservations: boolean;
        can_view_folio: boolean;
        can_block_rooms: boolean;
        can_manage_timeline_settings?: boolean;
        can_edit_rates?: boolean;
    };
};
export function shift(day: string, n: number) {
    return format(addDays(parseISO(day), n), 'yyyy-MM-dd');
}
export function dateLabel(day: string) {
    return format(parseISO(day), 'EEE, d MMM');
}
export function roomName(r: Room) {
    return r.number + (r.bed_label ? ' · ' + r.bed_label : '');
}
export function DateSteps({
    children,
    go,
    today = 'Today',
    inline = false,
}: {
    children: ReactNode;
    go: (direction: number) => void;
    today?: string;
    inline?: boolean;
}) {
    return (
        <div
            className={
                inline ? 'contents' : 'flex flex-wrap items-center gap-1'
            }
        >
            <div
                role="group"
                aria-label="Date navigation"
                className={
                    inline
                        ? 'inline-flex items-center rounded-md shadow-xs [&>button]:rounded-none [&>button]:shadow-none [&>button:first-child]:rounded-l-md [&>button:focus-visible]:z-10 [&>button:last-child]:rounded-r-md [&>button:not(:first-child)]:-ml-px'
                        : 'contents'
                }
            >
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Previous period"
                    onClick={() => go(-1)}
                >
                    <ChevronLeft />
                </Button>
                {children}
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Next period"
                    onClick={() => go(1)}
                >
                    <ChevronRight />
                </Button>
            </div>
            <Button
                variant={inline ? 'outline' : 'ghost'}
                onClick={() => go(0)}
            >
                {today}
            </Button>
        </div>
    );
}
export function rowsFor({ rooms, stays, blocks }: BoardProps) {
    const byRoom = new Map<string, Stay[]>();
    for (const stay of stays)
        for (const key of new Set(stay.segments.map((seg) => seg.row_key))) {
            const list = byRoom.get(key) ?? [];
            list.push(stay);
            byRoom.set(key, list);
        }
    return rooms.map((room) => ({
        room,
        stays: byRoom.get(room.row_key) ?? [],
        blocks: blocks.filter(
            (b) =>
                b.room_id === room.room_id &&
                (b.bed_id == null || b.bed_id === room.bed_id),
        ),
    }));
}
export function useBoard(props: BoardProps, timelineMode = false) {
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('all');
    const [group, setGroup] = useState('room_type');
    const [choice, setChoice] = useState<{
        room: Room;
        date: string;
        end: string;
    } | null>(null);
    const [type, setType] = useState('all');
    const [area, setArea] = useState('all');
    const types = new Map(
        props.rooms.map((r) => [String(r.room_type_id), r.room_type_name]),
    );
    const areas = new Map(
        props.rooms.map((r) => [
            String(r.room_group_id),
            r.room_group_name ?? 'Ungrouped',
        ]),
    );
    const needle = query.toLowerCase().trim();
    const filtered =
        !!needle || status !== 'all' || type !== 'all' || area !== 'all';
    const rows = rowsFor(props).filter(
        ({ room: r, stays }) =>
            (type === 'all' || String(r.room_type_id) === type) &&
            (area === 'all' || String(r.room_group_id) === area) &&
            (status === 'all' || r.housekeeping_status === status) &&
            (!needle ||
                [
                    roomName(r),
                    r.room_type_name,
                    r.room_group_name,
                    ...stays.flatMap((s) => [
                        s.reference,
                        s.guest_name,
                        s.group_name,
                    ]),
                ]
                    .join(' ')
                    .toLowerCase()
                    .includes(needle)),
    );
    function reset() {
        setQuery('');
        setType('all');
        setArea('all');
        setStatus('all');
    }
    const GroupIcon =
        group === 'room_type'
            ? BedDouble
            : group === 'room_group'
              ? Layers
              : List;
    const grouping = (
        <div className="relative">
            {timelineMode && (
                <GroupIcon
                    aria-hidden
                    className="pointer-events-none absolute top-1/2 left-3 z-10 size-4 -translate-y-1/2"
                />
            )}
            <EnumSelect
                aria-label="Group rooms by"
                className={timelineMode ? 'w-auto pl-9' : 'w-auto'}
                value={group}
                onValueChange={setGroup}
                options={props.groupingOptions.map((o) => ({
                    ...o,
                    label:
                        o.value === 'none'
                            ? 'No grouping'
                            : 'Group by ' + o.label.toLowerCase(),
                }))}
            />
        </div>
    );
    const filters = (
        <>
            <label className="relative min-w-48 flex-1">
                <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    aria-label="Find room, guest or reference"
                    type="search"
                    className="pl-9"
                    placeholder="Room, guest or reference"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </label>
            <EnumSelect
                aria-label="Housekeeping status"
                className="w-auto"
                options={[
                    { value: 'all', label: 'All housekeeping' },
                    ...props.statusOptions,
                ]}
                value={status}
                onValueChange={setStatus}
            />
            {!timelineMode && grouping}
            {timelineMode && types.size > 1 && (
                <EnumSelect
                    aria-label="Room type"
                    className="w-auto"
                    value={type}
                    onValueChange={setType}
                    options={[
                        { value: 'all', label: 'All room types' },
                        ...Array.from(types, ([value, label]) => ({
                            value,
                            label,
                        })),
                    ]}
                />
            )}
            {timelineMode && areas.size > 1 && (
                <EnumSelect
                    aria-label="Room group"
                    className="w-auto"
                    value={area}
                    onValueChange={setArea}
                    options={[
                        { value: 'all', label: 'All room groups' },
                        ...Array.from(areas, ([value, label]) => ({
                            value,
                            label,
                        })),
                    ]}
                />
            )}
            {filtered && (
                <Button variant="ghost" onClick={reset}>
                    Reset filters
                </Button>
            )}
        </>
    );
    function groups<T extends { room: Room }>(list: T[]) {
        return Array.from(
            Map.groupBy(list, ({ room: r }) =>
                group === 'none'
                    ? 'All rooms'
                    : group === 'room_group'
                      ? (r.room_group_name ?? 'Ungrouped')
                      : r.room_type_name,
            ),
        );
    }
    return {
        rows,
        group,
        filtered,
        unassigned: props.stays.filter(
            (s) =>
                area === 'all' &&
                (type === 'all' || String(s.room_type_id) === type) &&
                status === 'all' &&
                s.segments.some((seg) =>
                    seg.row_key.startsWith('unassigned-'),
                ) &&
                (!needle ||
                    [
                        s.reference,
                        s.guest_name,
                        s.group_name,
                        props.rooms.find(
                            (r) => r.room_type_id === s.room_type_id,
                        )?.room_type_name,
                    ]
                        .join(' ')
                        .toLowerCase()
                        .includes(needle)),
        ),
        grouping,
        filters,
        groups,
        reset,
        select: (room: Room, date: string, end = date) =>
            setChoice({ room, date, end }),
        modal: choice && (
            <RoomActionsDialog
                label={roomName(choice.room)}
                {...choice}
                reasons={props.blockReasons}
                permissions={props.permissions}
                close={() => setChoice(null)}
            />
        ),
    };
}
