import { Link, usePage } from '@inertiajs/react';
import { differenceInCalendarDays, parseISO, format } from 'date-fns';
import { ArrowRight, ArrowUpRight, BedDouble, UsersRound } from 'lucide-react';
import { useEffect, useRef, useState, type ReactElement } from 'react';
import {
    Popover,
    PopoverAnchor,
    PopoverContent,
} from '@/components/ui/popover';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/reservations';
import { roomName } from './board';
import type {
    StayViewRoom as Room,
    StayViewStay as Stay,
} from './front-desk-types';

export function StayStatus({ stay }: { stay: Stay }) {
    const tone =
        stay.status === 'confirmed'
            ? 'bg-sky-500/10 text-sky-800 dark:text-sky-300'
            : stay.status === 'checked_in'
              ? 'bg-emerald-500/10 text-emerald-800 dark:text-emerald-300'
              : 'bg-muted text-muted-foreground';
    return (
        <span
            className={
                'inline-flex shrink-0 items-center gap-1.5 rounded-full px-2 py-1 text-xs font-medium ' +
                tone
            }
        >
            <span className="size-1.5 rounded-full bg-current" />
            {stay.status[0].toUpperCase() +
                stay.status.slice(1).replaceAll('_', ' ')}
        </span>
    );
}

export function StayFacts({
    stay,
    rooms,
    compact = false,
}: {
    stay: Stay;
    rooms: Room[];
    compact?: boolean;
}) {
    const nights = differenceInCalendarDays(
        parseISO(stay.departure_date),
        parseISO(stay.arrival_date),
    );
    const assignments = stay.segments.map((segment) =>
        rooms.find((room) => room.row_key === segment.row_key),
    );
    const guests = [
        stay.adults + ' ' + (stay.adults === 1 ? 'adult' : 'adults'),
        stay.children > 0 &&
            stay.children + ' ' + (stay.children === 1 ? 'child' : 'children'),
    ]
        .filter(Boolean)
        .join(', ');
    return (
        <div
            className={'grid ' + (compact ? 'gap-3 text-xs' : 'gap-5 text-sm')}
        >
            <div className="flex items-center justify-between gap-2">
                <StayStatus stay={stay} />
                {stay.balance_due != null && (
                    <span
                        className={
                            stay.balance_due
                                ? 'text-amber-700 dark:text-amber-300'
                                : 'text-muted-foreground'
                        }
                    >
                        {stay.balance_due ? 'Balance due' : 'Nothing due'}
                    </span>
                )}
            </div>
            <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-1 rounded-lg bg-muted/60 p-3">
                {[stay.arrival_date, stay.departure_date].map((date, i) => (
                    <div
                        key={i}
                        className={
                            i
                                ? 'col-start-3 row-start-1 text-right'
                                : 'col-start-1 row-start-1'
                        }
                    >
                        <div className="text-xs text-muted-foreground">
                            {i ? 'Departure' : 'Arrival'}
                        </div>
                        <div className="mt-1 font-semibold tabular-nums">
                            {format(
                                parseISO(date),
                                compact ? 'd MMM' : 'd MMM yyyy',
                            )}
                        </div>
                        {!compact && (
                            <div className="text-xs text-muted-foreground">
                                {(i
                                    ? stay.departure_time
                                    : stay.arrival_time
                                )?.slice(0, 5)}
                            </div>
                        )}
                    </div>
                ))}
                <div className="col-start-2 row-start-1 flex flex-col items-center gap-1 text-xs text-muted-foreground">
                    <ArrowRight className="size-4" />
                    {nights} {nights === 1 ? 'night' : 'nights'}
                </div>
            </div>
            <div className="grid gap-2.5">
                {stay.segments.map((seg, i) => {
                    const r = assignments[i];
                    return (
                        <div
                            key={seg.first_night}
                            className="flex items-start gap-2"
                        >
                            <BedDouble className="size-4 shrink-0 text-muted-foreground" />
                            <div>
                                {r ? (
                                    <>
                                        <strong className="font-semibold">
                                            {roomName(r)}
                                        </strong>{' '}
                                        {r.room_type_name}
                                    </>
                                ) : (
                                    'Unassigned'
                                )}
                                {assignments.length > 1 && (
                                    <div className="text-xs text-muted-foreground">
                                        {format(
                                            parseISO(seg.first_night),
                                            'd MMM',
                                        )}{' '}
                                        –{' '}
                                        {format(
                                            parseISO(seg.last_night),
                                            'd MMM',
                                        )}{' '}
                                        (nights)
                                    </div>
                                )}
                            </div>
                        </div>
                    );
                })}
                <div className="flex items-center gap-2">
                    <UsersRound className="size-4 text-muted-foreground" />
                    {guests}
                </div>
            </div>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 border-t pt-3">
                {stay.booked_on && (
                    <>
                        <dt className="text-muted-foreground">Booked on</dt>
                        <dd className="text-right">
                            {format(parseISO(stay.booked_on), 'd MMM yyyy')}
                        </dd>
                    </>
                )}
                {stay.source && (
                    <>
                        <dt className="text-muted-foreground">Source</dt>
                        <dd className="text-right wrap-anywhere">
                            {stay.source.name}
                        </dd>
                    </>
                )}
                {stay.group_name && (
                    <>
                        <dt className="text-muted-foreground">Group</dt>
                        <dd className="text-right wrap-anywhere">
                            {stay.group_name}
                        </dd>
                    </>
                )}
            </dl>
        </div>
    );
}

export function StayHover({
    stay,
    rooms,
    canView,
    children,
}: {
    stay: Stay;
    rooms: Room[];
    canView: boolean;
    children: ReactElement;
}) {
    const property = usePage().props.currentProperty!.code;
    const [open, setOpen] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
    function stopTimer() {
        clearTimeout(timer.current);
        timer.current = undefined;
    }
    function hide() {
        stopTimer();
        setOpen(false);
    }
    function leave() {
        stopTimer();
        if (open) timer.current = setTimeout(hide, 180);
    }
    useEffect(() => () => clearTimeout(timer.current), []);
    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverAnchor
                asChild
                onPointerEnter={stopTimer}
                onPointerMove={(e) => {
                    if (
                        e.pointerType !== 'mouse' ||
                        e.buttons ||
                        open ||
                        timer.current !== undefined ||
                        !window.matchMedia(
                            '(hover: hover) and (min-width: 768px)',
                        ).matches
                    )
                        return;
                    timer.current = setTimeout(() => {
                        timer.current = undefined;
                        setOpen(true);
                    }, 350);
                }}
                onPointerLeave={leave}
                onPointerDown={hide}
                onDragStart={hide}
            >
                {children}
            </PopoverAnchor>
            {open && (
                <PopoverContent
                    sideOffset={6}
                    collisionPadding={12}
                    onOpenAutoFocus={(e) => e.preventDefault()}
                    onCloseAutoFocus={(e) => e.preventDefault()}
                    onPointerEnter={stopTimer}
                    onPointerLeave={leave}
                    className="grid max-h-[var(--radix-popover-content-available-height)] w-80 max-w-[calc(100vw-24px)] gap-3 overflow-auto rounded-xl shadow-lg"
                >
                    <div>
                        <h3 className="text-sm font-semibold wrap-anywhere">
                            {stay.guest_name ?? 'Reservation'}
                        </h3>
                        <p className="text-xs text-muted-foreground">
                            {stay.reference}
                            {stay.unit_count > 1
                                ? ' · ' + stay.unit_count + ' units'
                                : ''}
                        </p>
                    </div>
                    <StayFacts stay={stay} rooms={rooms} compact />
                    {canView && (
                        <Button size="sm" variant="outline" asChild>
                            <Link href={show([property, stay.reservation_id])}>
                                Open reservation
                                <ArrowUpRight />
                            </Link>
                        </Button>
                    )}
                </PopoverContent>
            )}
        </Popover>
    );
}
