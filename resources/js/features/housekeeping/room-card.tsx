import {
    BedSingle,
    ChevronDown,
    UserRound,
    StickyNote,
    Clock3,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { DateText } from '@/components/app/date-text';
import type { EnumOption } from '@/components/app/enum-select';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { AssignmentDialog } from '@/features/housekeeping/assignment-dialog';
import { StatusActions } from '@/features/housekeeping/status-actions';
import {
    statuses,
    stays,
    type Move,
    type Status,
} from '@/features/housekeeping/status-labels';

export type UpdateAccess = { property: string; canInspect: boolean };

type Unit = {
    status: Status;
    moves: Move[];
    stay: App.Enums.Housekeeping.HousekeepingStay;
    guest_name: string | null;
    guest_remark: string | null;
};
export type Bed = Unit & { bed_id: number; label: string };
export type Room = Unit & {
    room_id: number;
    priority_note: string | null;
    dirty_reason: string | null;
    adults: number;
    children: number;
    cleanings: {
        id: number;
        date: string;
        finished_date: string | null;
        started_time: string;
        finished_time: string | null;
        housekeeper_id: number;
        housekeeper_name: string;
    }[];
    number: string;
    room_type_name: string;
    room_group_name: string | null;
    out_of_service: {
        reason: App.Enums.Rooms.RoomBlockReason;
        starts_on: string;
        ends_on: string;
    } | null;
    assigned_to: number | null;
    assignee_name: string | null;
    is_priority: boolean;
    do_not_disturb: boolean;
    needs_maintenance: boolean;
    cleaning_in_progress: boolean;
    remark: string | null;
    arriving_today: boolean;
    departing_today: boolean;
    arrival_time: string | null;
    departure_time: string | null;
    beds: Bed[];
};

export function RoomCard({
    room,
    access,
    assignees,
}: {
    room: Room;
    access: UpdateAccess | null;
    assignees: EnumOption[];
}) {
    const [assigning, setAssigning] = useState(false);
    const assignButton = useRef<HTMLButtonElement>(null);
    const assignLabel = room.assigned_to === null ? 'Assign' : 'Reassign';

    const block = room.out_of_service;
    return (
        <Card
            role="article"
            aria-label={'Room ' + room.number}
            className="min-w-0 gap-3 rounded-none border-0 bg-transparent p-0 text-sm wrap-anywhere shadow-none"
        >
            <div className="space-y-1">
                <p className="font-medium">
                    {room.beds.length
                        ? room.beds.length +
                          ' beds · ' +
                          room.beds.filter((b) => b.stay === 'in_house')
                              .length +
                          ' staying over'
                        : stays[room.stay]}
                    {!room.beds.length &&
                        room.guest_name &&
                        ' · ' + room.guest_name}
                </p>
                {(room.departure_time || room.arrival_time) && (
                    <div className="flex flex-wrap gap-x-3 text-muted-foreground tabular-nums">
                        {room.departure_time && (
                            <span>Departure {room.departure_time}</span>
                        )}
                        {room.arrival_time && (
                            <span>Arrival {room.arrival_time}</span>
                        )}
                    </div>
                )}
                {block && (
                    <p className="text-muted-foreground">
                        <span className="capitalize">
                            {block.reason.replaceAll('_', ' ')}
                        </span>{' '}
                        · <DateText value={block.starts_on} /> –{' '}
                        <DateText value={block.ends_on} />
                    </p>
                )}
            </div>
            {(room.do_not_disturb ||
                room.is_priority ||
                room.needs_maintenance ||
                room.cleaning_in_progress) && (
                <div className="flex flex-wrap gap-2">
                    {room.do_not_disturb && (
                        <StatusBadge tone="danger">Do not disturb</StatusBadge>
                    )}
                    {room.is_priority && (
                        <StatusBadge tone="warning">Priority</StatusBadge>
                    )}
                    {room.needs_maintenance && (
                        <StatusBadge tone="warning">
                            Needs maintenance
                        </StatusBadge>
                    )}
                    {room.cleaning_in_progress && (
                        <StatusBadge tone="blue" icon={Clock3}>
                            Cleaning in progress
                        </StatusBadge>
                    )}
                </div>
            )}
            {room.dirty_reason && <p>{room.dirty_reason}</p>}
            {room.priority_note && <p>Priority · {room.priority_note}</p>}
            {!room.beds.length && room.guest_remark && (
                <p>Guest note · {room.guest_remark}</p>
            )}
            {room.remark && (
                <p className="flex items-start gap-2.5 rounded-xl bg-muted/70 px-3 py-2.5 whitespace-pre-wrap">
                    <StickyNote
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    />
                    {room.remark}
                </p>
            )}
            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-foreground/10 pt-4">
                <p className="flex min-w-0 flex-1 items-center gap-2">
                    <span className="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-primary">
                        <UserRound aria-hidden className="size-4.5" />
                    </span>
                    <span>
                        <span className="block text-xs text-muted-foreground">
                            Housekeeper
                        </span>
                        <span className="font-medium">
                            {room.assignee_name ?? 'Unassigned'}
                        </span>
                    </span>
                </p>
                {access && (
                    <Button
                        ref={assignButton}
                        type="button"
                        variant="outline"
                        className="h-9 rounded-lg border-foreground/15 shadow-none"
                        aria-label={assignLabel + ' room ' + room.number}
                        onClick={() => setAssigning(true)}
                    >
                        {assignLabel}
                    </Button>
                )}
                {assigning && access && (
                    <AssignmentDialog
                        room={room}
                        property={access.property}
                        assignees={assignees}
                        onClose={() => {
                            setAssigning(false);
                            assignButton.current?.focus();
                        }}
                    />
                )}
            </div>
            {access && <StatusActions room={room} access={access} />}
            {room.beds.length > 0 && (
                <Collapsible>
                    <CollapsibleTrigger asChild>
                        <Button
                            type="button"
                            variant="outline"
                            className="group min-h-11 w-full"
                            aria-label={'Beds for room ' + room.number}
                        >
                            <BedSingle /> Beds ({room.beds.length}){' '}
                            <ChevronDown className="ml-auto group-data-[state=open]:rotate-180" />
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent>
                        <ul className="divide-y">
                            {room.beds.map((bed) => (
                                <li
                                    key={bed.bed_id}
                                    className="grid min-w-0 gap-2 py-3 last:pb-0"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="font-medium">
                                            {bed.label}
                                            {bed.guest_remark && (
                                                <span className="block font-normal">
                                                    Guest note ·{' '}
                                                    {bed.guest_remark}
                                                </span>
                                            )}
                                        </h3>
                                        <StatusBadge
                                            tone={statuses[bed.status].tone}
                                        >
                                            {statuses[bed.status].label}
                                        </StatusBadge>
                                    </div>
                                    <p className="text-muted-foreground">
                                        {stays[bed.stay]}
                                        {bed.guest_name &&
                                            ' · ' + bed.guest_name}
                                    </p>
                                    {access && (
                                        <StatusActions
                                            room={room}
                                            bed={bed}
                                            access={access}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </Card>
    );
}
