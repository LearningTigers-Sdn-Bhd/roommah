import { BedSingle, ChevronDown, UserRound } from 'lucide-react';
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
};
export type Bed = Unit & { bed_id: number; label: string };
export type Room = Unit & {
    room_id: number;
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
    const status = statuses[room.status];
    const block = room.out_of_service;
    return (
        <Card
            role="article"
            aria-label={'Room ' + room.number}
            className="min-w-0 gap-3 p-4 text-sm wrap-anywhere"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-xl font-semibold tracking-tight tabular-nums">
                    <span className="sr-only">Room </span>
                    {room.number}
                </h2>
                <StatusBadge tone={status.tone}>{status.label}</StatusBadge>
            </div>
            <div className="space-y-1">
                <p className="text-muted-foreground">
                    {room.room_type_name}
                    {room.room_group_name && ' · ' + room.room_group_name}
                </p>
                <p>
                    {stays[room.stay]}
                    {room.guest_name && ' · ' + room.guest_name}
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
                        <StatusBadge>Cleaning in progress</StatusBadge>
                    )}
                </div>
            )}
            {room.remark && (
                <p className="rounded-md bg-muted p-2 whitespace-pre-wrap">
                    {room.remark}
                </p>
            )}
            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                <p className="flex min-w-0 flex-1 items-center gap-2">
                    <UserRound
                        aria-hidden
                        className="size-4 shrink-0 text-muted-foreground"
                    />
                    {room.assignee_name ?? 'Unassigned'}
                </p>
                {access && (
                    <Button
                        ref={assignButton}
                        type="button"
                        variant="outline"
                        className="min-h-11"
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
