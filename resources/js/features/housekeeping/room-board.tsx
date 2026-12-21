import { router, usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    Brush,
    ChevronDown,
    DoorOpen,
    Search,
    Sparkles,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { OfficeTabs } from '@/components/app/office-tabs';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { BoardView } from './board-view';
import { BoardHeader } from './board-header';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/housekeeping';
import { BulkDialog } from './bulk-dialog';
import type { Room, UpdateAccess } from './room-card';
import {
    filterRooms,
    type Flag,
    groupRooms,
    type Grouping,
    type Sort,
} from './room-filters';
import { RoomRow } from './room-row';
import { statuses, type Status } from './status-labels';

export type HousekeepingBoard = {
    date: string;
    counts: Record<
        Status | 'total' | 'priority' | 'dnd' | 'maintenance',
        number
    >;
    rooms: Room[];
};
const icons = {
    dirty: Brush,
    clean: Sparkles,
    inspected: BadgeCheck,
    out_of_service: Wrench,
};
const keys = Object.keys(statuses) as Status[];

export function RoomBoard({
    board,
    property,
    staff,
    access,
    canEdit,
    locked,
}: {
    board: HousekeepingBoard;
    property: string;
    staff: EnumOption[];
    access: UpdateAccess | null;
    canEdit: boolean;
    locked: boolean;
}) {
    const { url } = usePage();
    const query = new URLSearchParams(url.split('?')[1]);
    const status = keys.find((key) => key === query.get('status')) ?? null;
    const [search, setSearch] = useState('');
    const [who, setWho] = useState('all');
    const [flag, setFlag] = useState<Flag>('all');
    const [group, setGroup] = useState<Grouping>('group');
    const [sort, setSort] = useState<Sort>('number');
    const [showGuest, setGuest] = useState(false);
    const [showNotes, setNotes] = useState(true);
    const [selection, setSelection] = useState<number[]>([]);
    const [updating, setUpdating] = useState(false);
    const assignees = [{ value: 'unassigned', label: 'Unassigned' }, ...staff];
    const filtered = filterRooms(board.rooms, null, who, flag, search);
    const visible = status
        ? filtered.filter((r) => r.status === status)
        : filtered;
    const groups = groupRooms(visible, group, sort);
    const picked = new Set(selection);
    const selected = visible.filter((r) => picked.has(r.room_id));
    const exporting = selected.length ? selected : visible;
    const room_ids =
        exporting.length === board.rooms.length
            ? undefined
            : exporting.map((r) => r.room_id);
    const filtering = !!search || flag !== 'all' || who !== 'all' || !!status;
    const href = (value: Status | null) =>
        index(property, { query: { status: value ?? undefined } });
    function select(rooms: Room[]) {
        const next = new Set(selection);
        const remove = rooms.every((room) => next.has(room.room_id));
        for (const room of rooms) {
            if (remove) next.delete(room.room_id);
            else next.add(room.room_id);
        }
        setSelection([...next]);
    }
    function clear() {
        setSelection([]);
    }
    const header = (
        <BoardHeader
            {...{ property, board, locked, room_ids }}
            selected={selected.length > 0}
            count={exporting.length}
        />
    );
    if (!board.rooms.length)
        return (
            <>
                {header}
                <EmptyState
                    title="No active rooms"
                    description="Active rooms for this property will appear here."
                    icon={DoorOpen}
                />
            </>
        );
    return (
        <div className="@container grid min-w-0 gap-3">
            {header}
            <div className="flex flex-wrap items-center justify-between gap-2">
                <OfficeTabs
                    variant="segmented"
                    label="Room status"
                    items={[null, ...keys].map((key) => ({
                        href: href(key),
                        active: status === key,
                        icon: key ? icons[key] : DoorOpen,
                        label: key ? statuses[key].label : 'All rooms',
                        count: key
                            ? filtered.filter((room) => room.status === key)
                                  .length
                            : filtered.length,
                        preserveState: true,
                        preserveScroll: true,
                        onStart: clear,
                    }))}
                />
                {access && visible.length > 0 && (
                    <div className="flex min-h-9 flex-wrap items-center gap-2 text-sm">
                        <label className="flex cursor-pointer items-center gap-2 px-1">
                            <Checkbox
                                checked={
                                    selected.length === visible.length
                                        ? true
                                        : selected.length
                                          ? 'indeterminate'
                                          : false
                                }
                                onCheckedChange={() => select(visible)}
                            />
                            Select all {visible.length}
                        </label>
                        {selected.length > 0 && (
                            <>
                                <Button variant="ghost" onClick={clear}>
                                    Clear
                                </Button>
                                <Button
                                    className="ml-auto"
                                    disabled={selected.length > 500}
                                    onClick={() => setUpdating(true)}
                                >
                                    Update {selected.length} selected
                                </Button>
                            </>
                        )}
                    </div>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <div className="relative basis-full @2xl:min-w-52 @2xl:flex-1">
                    <Search
                        aria-hidden
                        className="absolute top-2.5 left-3 size-4 text-muted-foreground"
                    />
                    <Input
                        type="search"
                        aria-label="Search room number, type or group"
                        placeholder="Room number, type or group"
                        className="pl-9"
                        value={search}
                        onChange={(e) => {
                            setSearch(e.target.value);
                            clear();
                        }}
                    />
                </div>
                <EnumSelect
                    aria-label="Filter by housekeeper"
                    className="min-w-24 flex-1 @2xl:w-40 @2xl:flex-none"
                    value={who}
                    options={[
                        { value: 'all', label: 'All staff' },
                        ...assignees,
                    ]}
                    onValueChange={(v) => {
                        setWho(v);
                        clear();
                    }}
                />
                <EnumSelect<Flag>
                    aria-label="Filter by task"
                    className="min-w-24 flex-1 @2xl:w-44 @2xl:flex-none"
                    value={flag}
                    onValueChange={(v) => {
                        setFlag(v);
                        clear();
                    }}
                    options={[
                        { value: 'all', label: 'All tasks' },
                        { value: 'is_priority', label: 'Priority' },
                        { value: 'do_not_disturb', label: 'Do not disturb' },
                        { value: 'needs_maintenance', label: 'Maintenance' },
                        {
                            value: 'cleaning_in_progress',
                            label: 'Cleaning now',
                        },
                        { value: 'arriving_today', label: 'Arrivals' },
                        { value: 'departing_today', label: 'Departures' },
                        { value: 'stayover', label: 'Stayovers' },
                    ]}
                />
                <BoardView
                    {...{
                        group,
                        setGroup,
                        sort,
                        setSort,
                        showGuest,
                        setGuest,
                        showNotes,
                        setNotes,
                    }}
                />
                {filtering && (
                    <div className="ml-auto flex basis-full items-center justify-end gap-1 text-sm text-muted-foreground @4xl:basis-auto">
                        <span role="status">
                            {visible.length} of {board.rooms.length}
                        </span>
                        <Button
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                setFlag('all');
                                setWho('all');
                                clear();
                                if (status)
                                    router.get(
                                        href(null).url,
                                        {},
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    );
                            }}
                        >
                            Reset filters
                        </Button>
                    </div>
                )}
            </div>
            {(selected.length > 500 || (room_ids && room_ids.length > 500)) && (
                <p role="status">
                    Select up to 500 rooms at a time for a batch or filtered
                    export.
                </p>
            )}
            {!visible.length && (
                <EmptyState
                    icon={Search}
                    title="No matching rooms"
                    description="Try a different room number or reset the filters."
                />
            )}
            {groups.map(([title, rooms]) => {
                const count = rooms.filter(
                    (room) => room.status === 'dirty',
                ).length;
                return (
                    <Collapsible
                        key={group + title}
                        defaultOpen
                        className="min-w-0 overflow-hidden rounded-xl border bg-card"
                    >
                        <div className="flex items-center gap-3 bg-muted/45 px-3 @4xl:px-4">
                            {access && (
                                <Checkbox
                                    aria-label={'Select ' + title}
                                    checked={
                                        rooms.every((r) =>
                                            picked.has(r.room_id),
                                        )
                                            ? true
                                            : rooms.some((r) =>
                                                    picked.has(r.room_id),
                                                )
                                              ? 'indeterminate'
                                              : false
                                    }
                                    onCheckedChange={() => select(rooms)}
                                />
                            )}
                            <CollapsibleTrigger className="group flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-2 py-2 text-left text-sm font-semibold">
                                <span className="truncate">{title}</span>
                                <span className="text-xs font-normal text-muted-foreground">
                                    {rooms.length}
                                </span>
                                {count > 0 && (
                                    <span className="ml-auto shrink-0 text-xs font-medium text-amber-800 dark:text-amber-300">
                                        {count} dirty
                                    </span>
                                )}
                                <ChevronDown className="size-4 shrink-0 text-muted-foreground group-data-[state=closed]:-rotate-90" />
                            </CollapsibleTrigger>
                        </div>
                        <CollapsibleContent className="divide-y border-t">
                            <div className="hidden grid-cols-[1.05fr_1.2fr_1fr_1.1fr_1.55fr_2.25rem] gap-3 px-4 py-2 text-xs font-medium text-muted-foreground @4xl:grid">
                                <span className={access ? 'pl-7' : ''}>
                                    Room
                                </span>
                                <span>Stay</span>
                                <span>Status</span>
                                <span>Housekeeper</span>
                                <span>Cleaning log</span>
                            </div>
                            {rooms.map((room) => (
                                <RoomRow
                                    key={room.room_id}
                                    {...{
                                        room,
                                        staff,
                                        assignees,
                                        access,
                                        property,
                                        canEdit,
                                        showGuest,
                                        showNotes,
                                    }}
                                    date={board.date}
                                    checked={picked.has(room.room_id)}
                                    toggle={() => select([room])}
                                />
                            ))}
                        </CollapsibleContent>
                    </Collapsible>
                );
            })}
            {updating && access && selected.length > 0 && (
                <BulkDialog
                    rooms={selected}
                    access={access}
                    assignees={assignees}
                    close={() => setUpdating(false)}
                    complete={(failed) => {
                        setSelection(failed);
                        if (!failed.length) setUpdating(false);
                    }}
                />
            )}
        </div>
    );
}
