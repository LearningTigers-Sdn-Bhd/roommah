import {
    ArrowDownLeft,
    CalendarDays,
    Plus,
    ArrowUpRight,
    BellOff,
    ChevronRight,
    Flag,
    NotebookPen,
    UserRoundPlus,
    Wrench,
} from 'lucide-react';
import { Link } from '@inertiajs/react';
import { usePermissions } from '@/hooks/use-permissions';
import { index as blocks } from '@/routes/rooms/room-blocks';
import { DateText } from '@/components/app/date-text';
import { useState } from 'react';
import type { EnumOption } from '@/components/app/enum-select';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetDescription,
    SheetTrigger,
} from '@/components/ui/sheet';
import { cn } from '@/lib/utils';
import { AssignmentDialog } from './assignment-dialog';
import { CleaningCell, type Cleaning } from './cleaning-cell';
import { CleaningTimesDialog } from './cleaning-times-dialog';
import { RoomCard, type Room, type UpdateAccess } from './room-card';
import { RoomNotes } from './room-notes';
import { statuses, stays } from './status-labels';

function cleaningRecord(record: Room['cleanings'][number]): Cleaning {
    return {
        id: record.id,
        date: record.date,
        housekeeperId: record.housekeeper_id,
        housekeeper: record.housekeeper_name,
        inTime: record.started_time,
        outTime: record.finished_time,
        outDate: record.finished_date,
    };
}

export function RoomRow({
    room,
    property,
    date,
    access,
    canEdit,
    staff,
    assignees,
    checked,
    toggle,
    showGuest,
    showNotes,
}: {
    room: Room;
    property: string;
    date: string;
    access: UpdateAccess | null;
    canEdit: boolean;
    staff: EnumOption[];
    assignees: EnumOption[];
    checked: boolean;
    toggle: () => void;
    showGuest: boolean;
    showNotes: boolean;
}) {
    const { can } = usePermissions();
    const [assign, setAssign] = useState(false);
    const [open, setOpen] = useState(false);
    const [edit, setEdit] = useState<Cleaning | null | undefined>();
    const logs = room.cleanings.map(cleaningRecord);
    const cleaning = logs.find((log) => !log.outTime) ?? logs.at(-1) ?? null;
    const timing = {
        property,
        roomId: room.room_id,
        roomNumber: room.number,
        assigneeId: room.assigned_to,
        date,
        staff,
        canUpdate: !!access,
        canEdit,
        outOfService: !!room.out_of_service,
    };
    const status = statuses[room.status];
    const name = room.assignee_name;
    const note = [
        room.priority_note,
        !room.beds.length && room.guest_remark,
        room.remark,
    ]
        .filter(Boolean)
        .join(' · ');
    const pax = room.adults + room.children;
    const details = 'Open room ' + room.number;
    const worker = (
        <>
            {name ? (
                <span
                    aria-hidden
                    className="grid size-7 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                >
                    {name
                        .trim()
                        .split(/\s+/)
                        .slice(0, 2)
                        .map((word) => word[0])
                        .join('')}
                </span>
            ) : (
                <UserRoundPlus className="size-4 shrink-0" />
            )}
            <span className="truncate">
                {name ?? (access ? 'Assign' : 'Unassigned')}
            </span>
        </>
    );
    return (
        <article
            aria-label={'Room ' + room.number}
            className={cn(
                'grid min-w-0 grid-cols-[1fr_auto] items-center gap-x-3 gap-y-2 px-3 py-3 text-sm transition-colors hover:bg-muted/35 @4xl:grid-cols-[1.05fr_1.2fr_1fr_1.1fr_1.55fr_2.25rem] @4xl:px-4',
                checked && 'bg-primary/5',
            )}
        >
            <div className="flex min-w-0 items-center gap-3">
                {access && (
                    <Checkbox
                        aria-label={'Select room ' + room.number}
                        checked={checked}
                        onCheckedChange={toggle}
                    />
                )}
                <button
                    aria-label={details}
                    className="min-w-0 cursor-pointer text-left hover:text-primary"
                    onClick={() => setOpen(true)}
                >
                    <span className="block text-lg leading-6 font-semibold tracking-tight wrap-anywhere tabular-nums">
                        {room.number}
                    </span>
                    <span className="block truncate text-xs text-muted-foreground">
                        {room.room_type_name}
                    </span>
                </button>
            </div>
            <div className="col-span-2 row-start-2 min-w-0 @4xl:col-span-1 @4xl:row-auto">
                <div className="flex flex-wrap items-center gap-x-1.5 font-medium">
                    {room.beds.length
                        ? room.beds.filter((b) => b.status === 'dirty').length +
                          ' dirty / ' +
                          room.beds.length +
                          ' beds'
                        : stays[room.stay]}
                    {!room.beds.length && pax > 0 && (
                        <span className="text-xs font-normal text-muted-foreground">
                            · {pax} pax
                        </span>
                    )}
                </div>
                {showGuest && !room.beds.length && room.guest_name && (
                    <div className="truncate text-xs text-muted-foreground">
                        {room.guest_name}
                    </div>
                )}
                <div className="flex flex-wrap gap-x-2 text-xs text-muted-foreground tabular-nums">
                    {room.departure_time && (
                        <span className="inline-flex items-center gap-1">
                            <ArrowUpRight className="size-3" />
                            <span className="sr-only">Departure</span>
                            {room.departure_time}
                        </span>
                    )}
                    {room.arrival_time && (
                        <span className="inline-flex items-center gap-1">
                            <ArrowDownLeft className="size-3" />
                            <span className="sr-only">Arrival</span>
                            {room.arrival_time}
                        </span>
                    )}
                </div>
            </div>
            <div className="col-start-2 row-start-1 flex flex-wrap justify-end @4xl:col-auto @4xl:row-auto @4xl:justify-start">
                <button
                    className="cursor-pointer rounded-md hover:ring-1 hover:ring-border"
                    aria-label={
                        status.label +
                        ' · change or view status of ' +
                        room.number
                    }
                    onClick={() => setOpen(true)}
                >
                    <StatusBadge tone={status.tone}>{status.label}</StatusBadge>
                </button>
            </div>
            {access ? (
                <Button
                    variant="ghost"
                    className="-ml-2 min-w-0 justify-start px-2 font-normal"
                    aria-label={
                        'Assign room ' +
                        room.number +
                        (name ? ', currently ' + name : '')
                    }
                    onClick={() => setAssign(true)}
                >
                    {worker}
                </Button>
            ) : (
                <span className="flex min-w-0 items-center gap-2">
                    {worker}
                </span>
            )}
            <div className="col-span-2 row-start-4 min-w-0 wrap-anywhere @4xl:col-span-1 @4xl:row-auto">
                {room.do_not_disturb && !room.cleaning_in_progress ? (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setOpen(true)}
                    >
                        <BellOff className="text-destructive" />
                        Do not disturb
                    </Button>
                ) : (
                    <CleaningCell
                        {...timing}
                        compact
                        cleaning={cleaning}
                        canUpdate={
                            !!access &&
                            (room.status === 'dirty' ||
                                (!!cleaning && !cleaning.outTime))
                        }
                        summary={
                            cleaning &&
                            cleaning.housekeeperId === room.assigned_to ? (
                                <span className="text-xs tabular-nums">
                                    {cleaning.outTime
                                        ? cleaning.inTime +
                                          ' – ' +
                                          cleaning.outTime
                                        : 'Since ' + cleaning.inTime}
                                </span>
                            ) : undefined
                        }
                    />
                )}
            </div>
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetTrigger asChild>
                    <Button
                        size="icon"
                        variant="ghost"
                        aria-label={
                            'Room ' + room.number + ' details and notes'
                        }
                        className="col-start-2 row-start-3 justify-self-end text-muted-foreground @4xl:col-auto @4xl:row-auto"
                    >
                        <ChevronRight />
                    </Button>
                </SheetTrigger>
                <SheetContent className="w-full gap-5 overflow-y-auto px-5 py-6 sm:max-w-md sm:px-6 [&>button]:rounded-lg [&>button]:p-2 [&>button:hover]:bg-muted">
                    <SheetHeader className="gap-1.5 p-0 pr-8">
                        <SheetDescription className="flex items-center gap-1.5 text-xs font-medium">
                            <CalendarDays className="size-3.5" />
                            <DateText value={date} />
                        </SheetDescription>
                        <div className="flex flex-wrap items-center gap-3">
                            <SheetTitle className="text-2xl font-semibold tracking-tight wrap-anywhere">
                                Room {room.number}
                            </SheetTitle>
                            <StatusBadge tone={status.tone}>
                                {status.label}
                            </StatusBadge>
                        </div>
                        <p className="text-sm wrap-anywhere text-muted-foreground">
                            {room.room_type_name}
                            {room.room_group_name &&
                                ' · ' + room.room_group_name}
                        </p>
                    </SheetHeader>
                    <RoomCard
                        room={room}
                        access={access}
                        assignees={assignees}
                    />
                    {access && <RoomNotes room={room} property={property} />}
                    {can('rooms.block') && (
                        <Button
                            asChild
                            variant="ghost"
                            className="-my-2 justify-start gap-2.5 rounded-lg px-2 text-muted-foreground"
                        >
                            <Link href={blocks(property)}>
                                <Wrench />
                                Manage room blocks
                                <ArrowUpRight className="ml-auto" />
                            </Link>
                        </Button>
                    )}
                    <section className="grid gap-3 border-t border-foreground/10 pt-5 text-sm [&>div]:min-w-0 [&>div]:wrap-anywhere [&>div>p>span]:text-sm">
                        <h3 className="font-semibold">Cleaning log</h3>
                        {room.do_not_disturb && (
                            <p className="text-sm text-destructive">
                                Do not disturb. Check with the front desk before
                                entering.
                            </p>
                        )}
                        <CleaningCell {...timing} cleaning={cleaning} />
                        {logs
                            .filter((log) => log.id !== cleaning?.id)
                            .map((log) => (
                                <CleaningCell
                                    key={log.id}
                                    {...timing}
                                    canUpdate={false}
                                    cleaning={log}
                                />
                            ))}
                        {canEdit && cleaning && (
                            <Button
                                variant="ghost"
                                className="rounded-lg bg-muted/60 text-primary"
                                onClick={() => setEdit(null)}
                            >
                                <Plus /> Add missed cleaning
                            </Button>
                        )}
                        {edit !== undefined && (
                            <CleaningTimesDialog
                                {...timing}
                                cleaning={edit}
                                onClose={() => setEdit(undefined)}
                            />
                        )}
                    </section>
                </SheetContent>
            </Sheet>
            {(room.is_priority ||
                (room.do_not_disturb && room.cleaning_in_progress) ||
                room.needs_maintenance ||
                (showNotes && note)) && (
                <button
                    onClick={() => setOpen(true)}
                    className="col-span-full flex min-w-0 cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 text-left text-xs hover:underline @4xl:pl-7"
                >
                    {room.do_not_disturb && room.cleaning_in_progress && (
                        <span className="inline-flex items-center gap-1 font-medium text-destructive">
                            <BellOff className="size-3.5" />
                            Do not disturb
                        </span>
                    )}
                    {room.is_priority && (
                        <span className="inline-flex items-center gap-1 font-medium text-amber-800 dark:text-amber-300">
                            <Flag className="size-3.5" />
                            Priority
                        </span>
                    )}
                    {room.needs_maintenance && (
                        <span className="inline-flex items-center gap-1 font-medium">
                            <Wrench className="size-3.5" />
                            Maintenance
                        </span>
                    )}
                    {showNotes && note && (
                        <span className="inline-flex min-w-0 items-center gap-1.5 text-muted-foreground">
                            <NotebookPen className="size-3.5 shrink-0" />
                            <span className="truncate">{note}</span>
                        </span>
                    )}
                </button>
            )}
            {assign && access && (
                <AssignmentDialog
                    property={property}
                    room={room}
                    assignees={assignees}
                    onClose={() => setAssign(false)}
                />
            )}
        </article>
    );
}
