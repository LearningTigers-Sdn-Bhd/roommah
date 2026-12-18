import { Ban, BellOff, Plus, SprayCan } from 'lucide-react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { DateText } from '@/components/app/date-text';
import { Hint } from '@/components/app/hint';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { useJsonForm } from '@/hooks/use-json-form';
import { dnd, status as roomStatus } from '@/routes/housekeeping/rooms';
import { status as bedStatus } from '@/routes/housekeeping/rooms/beds';
import { roomName } from './board';
import type {
    StayViewBlock,
    StayViewRoom,
    StayViewStay,
} from './front-desk-types';
import { Section, StayRow } from './room-card-stay';
import { housekeepingLooks, type RoomState } from './room-states';

export type CardStay = {
    stay: StayViewStay;
    state: Extract<RoomState, 'arriving' | 'in_house' | 'departing'>;
};

export type RoomDay = {
    room: StayViewRoom;
    blocks: StayViewBlock[];
    stays: CardStay[];
    states: RoomState[];
};

export type RoomCardProps = RoomDay & {
    property: string;
    labels: Record<string, string>;
    showType: boolean;
    canCheckIn: boolean;
    canCheckOut: boolean;
    canBook: boolean;
    canBlock: boolean;
    canClean: boolean;
    canDnd: boolean;
    onOpen: (stay: StayViewStay) => void;
    onAction: (stay: StayViewStay, mode: 'check_in' | 'check_out') => void;
    onPlan: () => void;
};

export function RoomCard({
    room,
    blocks,
    stays,
    states,
    ...props
}: RoomCardProps) {
    const name = roomName(room);
    const housekeeping = housekeepingLooks[room.housekeeping_status];
    const free = !blocks.length && !stays.some((s) => s.state !== 'departing');
    const clean = props.canClean && room.housekeeping_status === 'dirty';
    const disturb = props.canDnd && states.includes('in_house');
    const book = free && props.canBook;
    const block = free && props.canBlock && !props.canBook;
    const args = { property: props.property, room: room.room_id };
    return (
        <Card
            role="article"
            aria-label={'Room ' + name}
            className="min-h-32 min-w-0 gap-0 overflow-hidden py-0 text-sm shadow-none"
        >
            <CardContent className="flex flex-wrap items-center gap-2 px-4 py-3">
                <div className="min-w-0 flex-1">
                    <h3 className="truncate text-lg font-semibold tabular-nums">
                        {name}
                    </h3>
                    {props.showType && (
                        <p className="truncate text-xs text-muted-foreground">
                            {room.room_type_name}
                        </p>
                    )}
                </div>
                {room.do_not_disturb && (
                    <StatusBadge tone="danger" icon={BellOff}>
                        Do not disturb
                    </StatusBadge>
                )}
                {housekeeping && (
                    <StatusBadge
                        tone={housekeeping.tone}
                        icon={housekeeping.icon}
                    >
                        {housekeeping.label}
                    </StatusBadge>
                )}
                <div className="flex items-center">
                    {(book || block) && (
                        <Hint label={book ? 'Plan stay' : 'Block'}>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8"
                                aria-label={
                                    (book ? 'Plan stay in ' : 'Block ') + name
                                }
                                onClick={props.onPlan}
                            >
                                {book ? <Plus /> : <Ban />}
                            </Button>
                        </Hint>
                    )}
                    {clean && (
                        <Quick
                            route={
                                room.bed_id
                                    ? bedStatus({ ...args, bed: room.bed_id })
                                    : roomStatus(args)
                            }
                            data={{ status: 'clean' }}
                            done={name + ' marked clean.'}
                            label={'Mark ' + name + ' clean'}
                            hint="Mark clean"
                        >
                            <SprayCan />
                        </Quick>
                    )}
                    {disturb && (
                        <Quick
                            key={String(room.do_not_disturb)}
                            route={dnd(args)}
                            data={{ value: !room.do_not_disturb }}
                            done={'Saved for ' + name + '.'}
                            label={
                                room.do_not_disturb
                                    ? 'Clear do not disturb, ' + name
                                    : 'Do not disturb, ' + name
                            }
                            hint={
                                room.do_not_disturb
                                    ? 'Clear DND'
                                    : 'Do not disturb'
                            }
                            pressed={room.do_not_disturb}
                        >
                            <BellOff />
                        </Quick>
                    )}
                </div>
            </CardContent>
            {stays.map(({ stay, state }) => (
                <StayRow
                    key={stay.unit_id}
                    stay={stay}
                    state={state}
                    full={stays.length === 1}
                    freeAfter={free}
                    {...props}
                />
            ))}
            {blocks.map((b) => (
                <Section key={b.id} state="blocked" labels={props.labels}>
                    <p className="font-medium text-foreground capitalize">
                        {b.reason?.replaceAll('_', ' ')}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Through <DateText value={b.ends_on} />
                    </p>
                </Section>
            ))}
            {free && !stays.length && (
                <Section state="vacant" labels={props.labels} />
            )}
        </Card>
    );
}

function Quick({
    route,
    data,
    done,
    label,
    hint,
    pressed,
    children,
}: {
    route: Parameters<ReturnType<typeof useJsonForm>['send']>[0];
    data: Record<string, string | boolean>;
    done: string;
    label: string;
    hint: string;
    pressed?: boolean;
    children: React.ReactNode;
}) {
    const form = useJsonForm(data);
    const error = form.refusal ?? Object.values(form.errors)[0];
    useEffect(() => {
        if (error) toast.error(label + ': ' + error);
    }, [error, label]);
    return (
        <Hint label={hint}>
            <Button
                variant="ghost"
                size="icon"
                className="size-8"
                aria-label={label}
                aria-pressed={pressed}
                disabled={form.processing}
                onClick={() => form.send(route, () => toast.success(done))}
            >
                {form.processing && <Spinner />}
                {children}
            </Button>
        </Hint>
    );
}
