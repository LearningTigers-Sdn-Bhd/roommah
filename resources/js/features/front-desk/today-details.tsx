import { ChartColumn, ChartPie } from 'lucide-react';
import { ChartCard } from './chart-card';
import { Link, usePage } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import {
    ArrowRight,
    ArrowUpRight,
    Banknote,
    BedDouble,
    CalendarCheck,
    Clock3,
    LogIn,
    LogOut,
    MessageSquare,
} from 'lucide-react';
import { useState } from 'react';
import { TaskPanel } from '@/components/app/task-panel';
import { StatusRing } from '@/components/app/status-ring';
import { StatStrip, Stat } from '@/components/app/stat-strip';
import { usePermissions } from '@/hooks/use-permissions';
import { rooms, timeline } from '@/routes/front-desk';
import { BookingList } from './booking-list';
import { index } from '@/routes/reservations';
import { index as housekeeping } from '@/routes/housekeeping';
import { SetupChecklist } from './setup-checklist';
import { Amount } from './performance';
import type { OverviewProps, Tiles } from './dashboard-view';
type Night = NonNullable<Tiles['tonight']>;
function Outlook({ nights, code }: { nights: Night['nights']; code: string }) {
    const [date, setDate] = useState('');
    const [mode, setMode] = useState('Occupancy');
    const current = nights.find((n) => n.date === date) ?? nights[0];
    if (!current) return null;
    const occupancy = mode === 'Occupancy';
    const value = (n: typeof current) =>
        occupancy ? n.occupancy_percent : Math.max(0, n.available - n.sold);
    const label = (n: typeof current) =>
        value(n) == null ? '—' : String(value(n)) + (occupancy ? '%' : '');
    const peak = Math.max(1, ...nights.map((n) => value(n) ?? 0));
    const steps = occupancy ? 4 : Math.min(4, peak);
    const max = occupancy
        ? Math.max(100, Math.ceil(peak / steps) * steps)
        : Math.ceil(peak / steps) * steps;
    return (
        <ChartCard
            title="Next seven nights"
            icon={ChartColumn}
            control={
                <div
                    role="group"
                    aria-label="Outlook measure"
                    className="flex gap-1 rounded-lg bg-muted p-0.5 text-xs font-medium"
                >
                    {['Occupancy', 'Free units'].map((m) => (
                        <button
                            key={m}
                            type="button"
                            aria-pressed={m === mode}
                            onClick={() => setMode(m)}
                            className="cursor-pointer rounded-md px-3 py-1.5 text-muted-foreground hover:text-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-xs"
                        >
                            {m}
                        </button>
                    ))}
                </div>
            }
        >
            <div className="grid gap-5 px-4 py-5 @lg:px-6">
                <div className="relative mt-5 mb-6 ml-9 h-32 @lg:ml-11">
                    {Array.from({ length: steps + 1 }, (_, i) => (
                        <div
                            key={i}
                            aria-hidden
                            className={
                                'absolute inset-x-0 border-t ' +
                                (i
                                    ? 'border-dashed'
                                    : 'border-muted-foreground/50')
                            }
                            style={{ bottom: (i / steps) * 100 + '%' }}
                        >
                            <span className="absolute right-full mr-2 -translate-y-1/2 text-[10px] text-muted-foreground tabular-nums @sm:text-xs">
                                {(i * max) / steps}
                                {occupancy ? '%' : ''}
                            </span>
                        </div>
                    ))}
                    <div className="absolute inset-0 grid grid-cols-7">
                        {nights.map((n) => (
                            <button
                                type="button"
                                key={n.date}
                                aria-label={
                                    format(parseISO(n.date), 'EEEE d MMMM') +
                                    ' · ' +
                                    label(n) +
                                    ' ' +
                                    mode
                                }
                                aria-pressed={current === n}
                                onClick={() => setDate(n.date)}
                                onFocus={() => setDate(n.date)}
                                className="group relative flex min-w-0 cursor-pointer items-end justify-center text-[10px] text-muted-foreground tabular-nums focus-visible:outline-primary aria-pressed:font-semibold aria-pressed:text-foreground @sm:text-xs"
                            >
                                <span
                                    className="relative w-3/5 max-w-10 rounded-t-md bg-primary/40 transition-[height,background-color] group-hover:bg-primary/70 group-aria-pressed:bg-primary motion-reduce:transition-none"
                                    style={{
                                        height:
                                            ((value(n) ?? 0) / max) * 100 + '%',
                                    }}
                                >
                                    <span className="absolute bottom-full left-1/2 mb-1 -translate-x-1/2 bg-card px-0.5">
                                        {label(n)}
                                    </span>
                                </span>
                                <span className="absolute top-full mt-2 group-aria-pressed:underline group-aria-pressed:underline-offset-4">
                                    {format(parseISO(n.date), 'EEE')}
                                </span>
                            </button>
                        ))}
                    </div>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span aria-live="polite">
                        <b className="font-medium">
                            {format(parseISO(current.date), 'd MMM')}
                        </b>
                        <span className="text-muted-foreground">
                            {' '}
                            ·{' '}
                            {current.available
                                ? (occupancy ? current.sold : value(current)) +
                                  ' of ' +
                                  current.available +
                                  (occupancy ? ' sold' : ' free')
                                : 'No inventory'}
                        </span>
                    </span>
                    <Link
                        className="inline-flex items-center gap-1 font-medium hover:underline"
                        href={timeline(code, { query: { from: current.date } })}
                    >
                        Timeline <ArrowRight className="size-4" />
                    </Link>
                </div>
            </div>
        </ChartCard>
    );
}
function Readiness({
    counts,
    code,
}: {
    counts: Record<string, number>;
    code: string;
}) {
    const { can } = usePermissions();
    const rows = [
        { status: 'clean', label: 'Clean', color: 'text-emerald-500' },
        { status: 'inspected', label: 'Inspected', color: 'text-sky-500' },
        { status: 'dirty', label: 'Dirty', color: 'text-amber-500' },
        { status: 'blocked', label: 'Blocked', color: 'text-rose-500' },
    ].map((r) => ({ ...r, count: counts[r.status] ?? 0 }));
    const total = rows.reduce((sum, r) => sum + r.count, 0);
    return (
        <ChartCard title="Room readiness" icon={ChartPie}>
            <div className="flex flex-col justify-between gap-5 px-4 py-5 @lg:px-6">
                <div className="flex min-h-43 flex-wrap items-center justify-center gap-x-6 gap-y-3">
                    <StatusRing
                        segments={rows}
                        value={String(total)}
                        label={total === 1 ? 'Room' : 'Rooms'}
                    />
                    <dl className="min-w-32 flex-1 space-y-3 text-sm">
                        {rows.map((r) => (
                            <div
                                className="flex items-center justify-between"
                                key={r.status}
                            >
                                <dt className="flex items-center gap-2">
                                    <span
                                        className={
                                            'size-2 rounded-full bg-current ' +
                                            r.color
                                        }
                                    />
                                    {r.label}
                                </dt>
                                <dd className="font-semibold tabular-nums">
                                    {r.count}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
                <div className="flex flex-wrap justify-between gap-2 text-sm font-medium">
                    <Link
                        className="inline-flex items-center gap-1 hover:underline"
                        href={rooms(code)}
                    >
                        Room view <ArrowRight className="size-4" />
                    </Link>
                    {can('housekeeping.view') && (
                        <Link
                            className="inline-flex items-center gap-1 hover:underline"
                            href={housekeeping(code)}
                        >
                            Housekeeping <ArrowRight className="size-4" />
                        </Link>
                    )}
                </div>
            </div>
        </ChartCard>
    );
}
export function TodayDetails({
    tiles,
    todo,
}: Pick<OverviewProps, 'tiles' | 'todo'>) {
    const { currentProperty, auth, supportAccess } = usePage().props;
    const { can } = usePermissions();
    if (!currentProperty) return null;
    const { code } = currentProperty;
    const night = tiles?.tonight;
    const month = tiles?.month;
    return (
        <>
            <div
                className={
                    tiles?.new_bookings
                        ? 'grid min-w-0 grid-cols-1 gap-4 @4xl:grid-cols-2 [&>section]:min-h-[calc(15rem+6px)]'
                        : ''
                }
            >
                {todo && (
                    <TaskPanel
                        tasks={todo.items}
                        total={todo.total}
                        more={
                            <Link
                                className="font-medium hover:underline"
                                href={index(code)}
                            >
                                Open reservations for more tasks →
                            </Link>
                        }
                        renderTask={(item, i) => {
                            const overdue = item.kind === 'overdue';
                            const Icon = overdue
                                ? Clock3
                                : item.kind === 'arrival'
                                  ? LogIn
                                  : item.kind === 'departure'
                                    ? LogOut
                                    : MessageSquare;
                            const action =
                                item.action === 'check_in'
                                    ? 'Check in'
                                    : item.action === 'check_out'
                                      ? 'Check out'
                                      : 'View';
                            const detail = [item.reference, item.room_type_name]
                                .filter(Boolean)
                                .join(' · ');
                            return (
                                <li key={item.kind + i}>
                                    <Link
                                        href={item.url}
                                        className="flex items-center gap-2 px-4 py-1.5 text-sm hover:bg-muted/50 @lg:px-6"
                                    >
                                        <Icon
                                            className={
                                                'size-4 shrink-0 ' +
                                                (overdue
                                                    ? 'text-rose-500'
                                                    : item.kind === 'arrival'
                                                      ? 'text-sky-500'
                                                      : 'text-amber-500')
                                            }
                                        />
                                        <span className="flex min-w-0 flex-1 flex-col">
                                            <span className="font-medium wrap-anywhere">
                                                {item.guest_name ??
                                                    item.group_name ??
                                                    (item.active_count
                                                        ? item.active_count +
                                                          ' active guest requests'
                                                        : item.reference)}
                                            </span>
                                            <span className="truncate text-xs text-muted-foreground">
                                                {overdue
                                                    ? 'Overdue departure · '
                                                    : ''}
                                                {item.guest_name ||
                                                item.group_name
                                                    ? detail
                                                    : item.room_type_name}
                                            </span>
                                        </span>
                                        <span className="flex shrink-0 items-center gap-1 text-xs font-medium">
                                            {action}
                                            <ArrowUpRight className="size-3.5" />
                                        </span>
                                    </Link>
                                </li>
                            );
                        }}
                    />
                )}
                {tiles?.new_bookings && (
                    <BookingList bookings={tiles.new_bookings} code={code} />
                )}
            </div>
            {night && tiles?.room_readiness && (
                <div className="grid min-w-0 grid-cols-1 gap-5 @3xl:grid-cols-[minmax(0,1.4fr)_minmax(21rem,1fr)]">
                    <Outlook nights={night.nights} code={code} />
                    <Readiness counts={tiles.room_readiness} code={code} />
                </div>
            )}
            {month && (
                <section className="grid gap-3">
                    <h2 className="font-semibold tracking-tight">
                        {month.month} overview
                    </h2>
                    <StatStrip label="Monthly figures">
                        <Stat
                            icon={Banknote}
                            label="Posted revenue"
                            note="Month to date"
                        >
                            <Amount value={month.posted_revenue} />
                        </Stat>
                        <Stat
                            icon={CalendarCheck}
                            label="Booked amount"
                            note="Full month"
                        >
                            <Amount value={month.booked_amount} />
                        </Stat>
                        <Stat
                            icon={BedDouble}
                            label="Booked nights"
                            note="Full month"
                        >
                            {month.booked_nights}
                        </Stat>
                    </StatStrip>
                </section>
            )}
            {night && night.by_room_type.length > 0 && (
                <section>
                    <div className="mb-3 flex justify-between gap-2">
                        <h2 className="font-semibold tracking-tight">
                            Free tonight
                        </h2>
                        <Link
                            href={index(code)}
                            className="inline-flex items-center gap-1 text-sm font-medium hover:underline"
                        >
                            All reservations <ArrowRight className="size-4" />
                        </Link>
                    </div>
                    <div className="grid gap-3 @lg:grid-cols-2 @4xl:grid-cols-3">
                        {night.by_room_type.map((r) => (
                            <div
                                key={r.room_type_id}
                                className="rounded-2xl border bg-card p-4"
                            >
                                <h3 className="font-medium wrap-anywhere">
                                    {r.name}
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {r.free} of {r.available}{' '}
                                    {r.sell_unit === 'bed' ? 'beds' : 'rooms'}{' '}
                                    free · {r.sold} sold
                                </p>
                                <div className="mt-3 h-1.5 rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-emerald-500"
                                        style={{
                                            width:
                                                (r.available
                                                    ? Math.min(
                                                          100,
                                                          (100 * r.free) /
                                                              r.available,
                                                      )
                                                    : 0) + '%',
                                        }}
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                </section>
            )}
            {auth.user?.email_verified_at &&
                can('settings.manage') &&
                !supportAccess &&
                currentProperty.status === 'live' && (
                    <SetupChecklist key={code} code={code} />
                )}
        </>
    );
}
