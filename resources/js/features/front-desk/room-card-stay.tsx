import { differenceInCalendarDays, parseISO } from 'date-fns';
import { Users } from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import { CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { roomStates, type RoomState } from './room-states';
import type { CardStay, RoomCardProps as Props } from './room-card';

/** One full-width band of a card, tinted by what the room is doing. */
export function Section({
    state,
    labels,
    aside,
    children,
}: {
    state: RoomState;
    labels: Record<string, string>;
    aside?: React.ReactNode;
    children?: React.ReactNode;
}) {
    const { tint, icon: Icon } = roomStates[state];
    return (
        <CardContent className={cn('flex-1 border-t px-4 py-3', tint)}>
            <p className="flex items-center gap-1.5 text-xs font-semibold">
                <Icon aria-hidden className="size-3.5" />
                {labels[state]}
                <span className="ml-auto">{aside}</span>
            </p>
            {children && <div className="mt-2">{children}</div>}
        </CardContent>
    );
}

/** "Out today", "4 nights, out 20 Dec": what the desk needs, not two raw dates. */
function When({ stay, state }: CardStay) {
    const nights = differenceInCalendarDays(
        parseISO(stay.departure_date),
        parseISO(stay.arrival_date),
    );
    const length = nights + (nights === 1 ? ' night' : ' nights');
    if (state === 'departing') return <>Out today · {length}</>;
    return (
        <>
            {state === 'arriving' && length + ' · '}
            Out <DateText value={stay.departure_date} />
        </>
    );
}

function count(n: number, word: string) {
    return n + ' ' + word + (n === 1 ? '' : word === 'child' ? 'ren' : 's');
}

function Fact({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="min-w-0">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="truncate font-medium text-foreground">{children}</dd>
        </div>
    );
}

export function StayRow({
    stay,
    state,
    full,
    freeAfter,
    labels,
    canCheckIn,
    canCheckOut,
    onOpen,
    onAction,
}: CardStay & {
    /** Only one stay on the card: there is room for the extra facts. */
    full: boolean;
    freeAfter: boolean;
} & Pick<
        Props,
        'labels' | 'canCheckIn' | 'canCheckOut' | 'onOpen' | 'onAction'
    >) {
    const guest = stay.guest_name ?? stay.reference;
    const people = stay.adults + stay.children;
    const mode =
        stay.status === 'confirmed' && canCheckIn
            ? 'check_in'
            : stay.status === 'checked_in' && canCheckOut
              ? 'check_out'
              : null;
    return (
        <Section
            state={state}
            labels={labels}
            aside={
                stay.balance_due && (
                    <span className="text-amber-900 dark:text-amber-300">
                        Balance due
                    </span>
                )
            }
        >
            <div className="flex flex-wrap items-end justify-between gap-2 text-foreground">
                <div className="min-w-0">
                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={() => onOpen(stay)}
                            className="min-w-0 truncate rounded-sm font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            {guest}
                        </button>
                        <span className="flex items-center gap-1 text-xs text-muted-foreground">
                            <Users aria-hidden className="size-3" />
                            {people}
                            <span className="sr-only">guests</span>
                        </span>
                    </div>
                    <p className="text-xs text-muted-foreground tabular-nums">
                        <When stay={stay} state={state} />
                    </p>
                </div>
                {mode && (
                    <Button
                        size="sm"
                        variant="outline"
                        className="ml-auto"
                        aria-label={
                            (mode === 'check_in' ? 'Check in ' : 'Check out ') +
                            guest
                        }
                        onClick={() => onAction(stay, mode)}
                    >
                        {mode === 'check_in' ? 'Check in' : 'Check out'}
                    </Button>
                )}
            </div>
            {full && (
                <dl className="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-current/10 pt-3 text-xs">
                    <Fact label="Stay">
                        <DateText value={stay.arrival_date} /> to{' '}
                        <DateText value={stay.departure_date} />
                    </Fact>
                    <Fact label="Reference">{stay.reference}</Fact>
                    <Fact label="Guests">
                        {count(stay.adults, 'adult')}
                        {stay.children > 0 &&
                            ', ' + count(stay.children, 'child')}
                    </Fact>
                    {state === 'departing' && freeAfter && (
                        <Fact label="Next">Free after check-out</Fact>
                    )}
                    {stay.group_name && (
                        <Fact label="Group">{stay.group_name}</Fact>
                    )}
                </dl>
            )}
        </Section>
    );
}
