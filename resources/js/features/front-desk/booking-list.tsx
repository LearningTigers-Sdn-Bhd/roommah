import { Link } from '@inertiajs/react';
import { CalendarPlus, ArrowUpRight } from 'lucide-react';
import { format, parseISO } from 'date-fns';
import { TaskPanel } from '@/components/app/task-panel';
import { index, show } from '@/routes/reservations';
import type { Tiles } from './dashboard-view';
export function BookingList({
    bookings,
    code,
}: {
    bookings: NonNullable<Tiles['new_bookings']>;
    code: string;
}) {
    return (
        <TaskPanel
            title="Booked today"
            icon={CalendarPlus}
            tasks={bookings.rows}
            total={bookings.reservations}
            badge={
                <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                    {bookings.reservations}
                </span>
            }
            empty={
                <div className="flex items-center gap-3 px-4 py-4 text-sm @lg:px-6">
                    <span className="grid size-10 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground">
                        <CalendarPlus aria-hidden className="size-5" />
                    </span>
                    <div>
                        <p className="font-semibold">No bookings yet today</p>
                        <p className="mt-0.5 text-muted-foreground">
                            New reservations will appear here as they come in.
                        </p>
                    </div>
                </div>
            }
            more={
                <Link
                    className="font-medium hover:underline"
                    href={index(code)}
                >
                    Showing the latest {bookings.rows.length} · All reservations
                    →
                </Link>
            }
            renderTask={(r) => (
                <li key={r.id}>
                    <Link
                        href={show({ property: code, reservation: r.id })}
                        className="flex items-center gap-2 px-4 py-1.5 text-sm hover:bg-muted/50 @lg:px-6"
                    >
                        <time className="text-xs text-muted-foreground tabular-nums">
                            {r.created}
                        </time>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-medium">
                                {r.guest ?? r.reference}
                            </span>
                            <span className="block truncate text-xs text-muted-foreground">
                                {r.guest && r.reference + ' · '}
                                {format(parseISO(r.arrival), 'd MMM')} –{' '}
                                {format(parseISO(r.departure), 'd MMM yyyy')}
                            </span>
                        </span>
                        <span className="shrink-0 text-xs">
                            {r.units} {r.units === 1 ? 'unit' : 'units'}
                        </span>
                        <ArrowUpRight className="size-3.5 shrink-0" />
                    </Link>
                </li>
            )}
        />
    );
}
