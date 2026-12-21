import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { LayoutGrid } from 'lucide-react';
import { DatePicker } from '@/components/app/date-picker';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { UnitActionPreviewDialog } from '@/components/app/unit-action-preview-dialog';
import { OfficeTabs } from '@/components/app/office-tabs';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/hooks/use-permissions';
import { rooms } from '@/routes/front-desk';
import {
    useBoard,
    roomName,
    DateSteps,
    shift,
    type BoardProps,
} from '@/features/front-desk/board';
import { RoomCard, type CardStay } from '@/features/front-desk/room-card';
import { roomStates, type RoomState } from '@/features/front-desk/room-states';
import { StaySheet } from '@/features/front-desk/stay-sheet';
import type { StayViewStay } from '@/features/front-desk/front-desk-types';
type Action = {
    stay: StayViewStay;
    mode: 'check_in' | 'check_out';
    room: BoardProps['rooms'][number];
};
export default function Rooms(
    props: BoardProps & { showOptions: { value: string; label: string }[] },
) {
    const board = useBoard(props, true);
    const { currentProperty, businessDate, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const [filter, setFilter] = useState('all');
    const [action, setAction] = useState<Action | null>(null);
    const [peek, setPeek] = useState<StayViewStay | null>(null);
    const property = currentProperty!.code;
    const date = props.window.from;
    const today = businessDate ?? props.window.business_date;
    const writable =
        currentProperty!.status !== 'pending_approval' && !supportAccess;
    function visit(d: string) {
        router.get(rooms.url(property), { date: d }, { preserveState: true });
    }
    const rows = board.rows.map((row) => {
        const active = row.stays.filter((s) =>
            s.segments.some(
                (seg) =>
                    seg.row_key === row.room.row_key &&
                    seg.first_night <= date &&
                    seg.last_night >= date,
            ),
        );
        const leaving = row.stays.filter(
            (s) =>
                s.departure_date === date &&
                s.segments.some(
                    (seg) =>
                        seg.row_key === row.room.row_key &&
                        seg.last_night === shift(date, -1),
                ),
        );
        const lines: CardStay[] = [
            ...leaving.map((stay) => ({ stay, state: 'departing' as const })),
            ...active.map((stay) => ({
                stay,
                state:
                    stay.arrival_date === date
                        ? ('arriving' as const)
                        : ('in_house' as const),
            })),
        ];
        const states: RoomState[] = [...new Set(lines.map((l) => l.state))];
        if (row.blocks.length) states.push('blocked');
        if (!states.length) states.push('vacant');
        return { ...row, stays: lines, states };
    });
    const visible = rows.filter(
        (r) => filter === 'all' || r.states.includes(filter as RoomState),
    );
    const labels = Object.fromEntries(
        props.showOptions.map((o) => [o.value, o.label]),
    );
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Room view" />
            <PageHeader
                title="Room view"
                description="See who is arriving, staying or leaving. Housekeeping shows the latest status."
            />
            <div className="flex flex-wrap items-center gap-1.5">
                <DateSteps
                    inline
                    go={(n) => visit(n ? shift(date, n) : today)}
                    today="Today"
                >
                    <DatePicker
                        label="Room date"
                        businessDate={today}
                        value={date}
                        onValueChange={(d) => d && visit(d)}
                    />
                </DateSteps>
                {board.filters}
                <div className="ml-auto">{board.grouping}</div>
            </div>
            <OfficeTabs
                variant="segmented"
                label="Show rooms by state"
                items={[
                    { value: 'all', label: 'All units' },
                    ...props.showOptions,
                ].map((o) => ({
                    label: o.label,
                    icon: roomStates[o.value as RoomState]?.icon ?? LayoutGrid,
                    count:
                        o.value === 'all'
                            ? rows.length
                            : rows.filter((r) =>
                                  r.states.includes(o.value as RoomState),
                              ).length,
                    active: filter === o.value,
                    onSelect: () => setFilter(o.value),
                }))}
            />
            {!visible.length && (
                <div className="text-center">
                    <EmptyState
                        title={
                            props.rooms.length
                                ? 'No matching rooms'
                                : 'No rooms yet'
                        }
                        description={
                            props.rooms.length
                                ? 'Try another status or search term.'
                                : 'Add rooms under Products to start planning stays.'
                        }
                    />
                    {!!props.rooms.length && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                board.reset();
                                setFilter('all');
                            }}
                        >
                            Reset all filters
                        </Button>
                    )}
                </div>
            )}
            <div className="flex flex-wrap gap-x-6 gap-y-4">
                {board.groups(visible).map(([name, group]) => (
                    <section
                        key={name}
                        className="max-w-full min-w-0"
                        // Small groups share a row: wide enough for their own cards, then grow.
                        style={{
                            maxWidth: group.length > 1 ? undefined : '26rem',
                            flex: `${group.length} 1 calc(${Math.min(group.length, 5)} * 17rem + ${Math.min(group.length, 5) - 1} * 0.5rem)`,
                        }}
                    >
                        <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold after:h-px after:flex-1 after:bg-border">
                            {name}
                            <span className="inline-grid min-w-5 place-items-center rounded-full bg-muted px-1.5 text-[11px] leading-5 font-semibold text-muted-foreground tabular-nums">
                                {group.length}
                            </span>
                        </h2>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,17rem),1fr))] gap-2">
                            {group.map((day) => (
                                <RoomCard
                                    key={day.room.row_key}
                                    {...day}
                                    property={property}
                                    labels={labels}
                                    showType={name !== day.room.room_type_name}
                                    canCheckIn={
                                        writable && can('front-desk.check-in')
                                    }
                                    canCheckOut={
                                        writable && can('front-desk.check-out')
                                    }
                                    canBook={
                                        writable &&
                                        date >= today &&
                                        props.permissions
                                            .can_manage_reservations
                                    }
                                    canBlock={
                                        writable &&
                                        date >= today &&
                                        props.permissions.can_block_rooms
                                    }
                                    canClean={
                                        writable && can('housekeeping.update')
                                    }
                                    canDnd={
                                        writable &&
                                        date === today &&
                                        can('housekeeping.update')
                                    }
                                    onOpen={setPeek}
                                    onAction={(stay, mode) =>
                                        setAction({
                                            stay,
                                            mode,
                                            room: day.room,
                                        })
                                    }
                                    onPlan={() => board.select(day.room, date)}
                                />
                            ))}
                        </div>
                    </section>
                ))}
            </div>
            {board.modal}
            <StaySheet
                stay={peek}
                setStay={setPeek}
                props={props}
                property={property}
                canPlan={false}
                setMove={() => undefined}
            />
            {action && (
                <UnitActionPreviewDialog
                    property={property}
                    reservationId={action.stay.reservation_id}
                    unitId={action.stay.unit_id}
                    reference={action.stay.reference}
                    mode={action.mode}
                    roomContext={{
                        stay: action.stay,
                        room: roomName(action.room),
                        type: action.room.room_type_name,
                        canViewFolio: props.permissions.can_view_folio,
                    }}
                    onClose={() => setAction(null)}
                />
            )}
        </div>
    );
}
