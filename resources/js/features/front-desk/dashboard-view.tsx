import { Head, Link, usePage } from '@inertiajs/react';
import {
    ChartNoAxesCombined,
    CalendarDays,
    Plus,
    UserRoundPlus,
    Moon,
    ArrowUpRight,
    ChevronRight,
} from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { OfficeTabs } from '@/components/app/office-tabs';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { LuggageTrolley } from './luggage-trolley';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes/property';
import { timeline } from '@/routes/front-desk';
import { newMethod, index } from '@/routes/reservations';
import { panel } from '@/routes/night-audit';
import { TodayDetails } from './today-details';
import { Performance, type PerformanceProps } from './performance';
import type { DashboardTodoItem } from './front-desk-types';
type Count = { remaining: number; total: number };
export type Tiles = {
    arrivals: Count | null;
    departures: Count | null;
    in_house: number | null;
    tonight: {
        rooms_free: number;
        beds_free: number | null;
        occupancy_percent: number | null;
        nights: {
            date: string;
            occupancy_percent: number | null;
            sold: number;
            available: number;
        }[];
        by_room_type: {
            room_type_id: number;
            name: string;
            sell_unit: string;
            free: number;
            sold: number;
            available: number;
        }[];
    } | null;
    room_readiness: Record<string, number> | null;
    new_bookings: {
        reservations: number;
        units: number;
        rows: {
            id: number;
            reference: string;
            guest: string | null;
            created: string;
            units: number;
            arrival: string;
            departure: string;
        }[];
    } | null;
    month: {
        month: string;
        from: string;
        to: string;
        posted_revenue: string;
        booked_amount: string;
        booked_nights: number;
    } | null;
};
export type OverviewProps = Partial<PerformanceProps> & {
    tab: 'today' | 'performance';
    canViewPerformance?: boolean;
    dateContext?: { alert: { message: string } | null };
    tiles?: Tiles;
    todo?: { items: DashboardTodoItem[]; total: number };
};
export function DashboardView({
    tab,
    canViewPerformance,
    dateContext,
    tiles,
    todo,
    performance,
    presets,
    pickableMonths,
}: OverviewProps) {
    const { currentProperty, businessDate, supportAccess } = usePage().props;
    const { can } = usePermissions();
    if (!currentProperty) return null;
    const { name, code } = currentProperty;
    const night = tiles?.tonight;
    const first = night?.nights[0];
    const book =
        can('reservations.manage') &&
        !supportAccess &&
        currentProperty.status === 'live';
    const metrics =
        tiles?.arrivals && tiles.departures
            ? [
                  {
                      label: 'Arrivals',
                      color: 'bg-sky-500',
                      value: tiles.arrivals.remaining,
                      detail: tiles.arrivals.total
                          ? 'of ' + tiles.arrivals.total + ' left to check in'
                          : 'None expected today',
                      filter: 'arrivals',
                  },
                  {
                      label: 'Departures',
                      color: 'bg-amber-500',
                      value: tiles.departures.remaining,
                      detail: tiles.departures.total
                          ? 'of ' +
                            tiles.departures.total +
                            ' left to check out'
                          : 'None expected today',
                      filter: 'departures',
                  },
                  {
                      label: 'In house',
                      color: 'bg-emerald-500',
                      value: tiles.in_house,
                      detail: 'Checked-in units',
                      filter: 'in_house',
                  },
                  {
                      label: 'New bookings',
                      color: 'bg-violet-500',
                      value: tiles.new_bookings?.reservations,
                      detail:
                          (tiles.new_bookings?.units ?? 0) === 1
                              ? '1 unit booked today'
                              : (tiles.new_bookings?.units ?? 0) +
                                ' units booked today',
                      filter: 'all',
                  },
              ]
            : [];
    const availability = timeline(code, {
        query: businessDate ? { from: businessDate } : {},
    });
    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-5 py-3 sm:py-5">
            <Head title="Dashboard" />
            <PageHeader
                title="Dashboard"
                description={
                    'Arrivals, departures and occupancy for ' +
                    currentProperty.name +
                    '.'
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2 @max-lg:ml-auto">
                        {can('night-audit.run') &&
                            currentProperty.status === 'live' && (
                                <Button asChild variant="ghost">
                                    <Link
                                        href={panel(code)}
                                        title="Night audit"
                                    >
                                        <Moon />
                                        <span className="@max-lg:sr-only">
                                            Night audit
                                        </span>
                                    </Link>
                                </Button>
                            )}
                        {book && can('front-desk.check-in') && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={newMethod(code, {
                                        query: { walk_in: 1 },
                                    })}
                                >
                                    <UserRoundPlus />
                                    Walk-in
                                </Link>
                            </Button>
                        )}
                        {book && (
                            <Button asChild>
                                <Link href={newMethod(code)}>
                                    <Plus />
                                    New reservation
                                </Link>
                            </Button>
                        )}
                    </div>
                }
            />
            {dateContext?.alert && (
                <p
                    role="status"
                    className="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm"
                >
                    {dateContext.alert.message}
                </p>
            )}
            {canViewPerformance && (
                <OfficeTabs
                    label="Dashboard"
                    variant="segmented"
                    items={[
                        {
                            label: 'Today',
                            icon: CalendarDays,
                            active: tab === 'today',
                            href: dashboard(code, {
                                query: { tab: 'today' },
                            }),
                        },
                        {
                            label: 'Performance',
                            icon: ChartNoAxesCombined,
                            active: tab === 'performance',
                            href: dashboard(code, {
                                query: { tab: 'performance' },
                            }),
                        },
                    ]}
                />
            )}
            {tab === 'today' && (
                <>
                    <section className="overflow-hidden rounded-2xl border bg-card">
                        <div className="relative isolate bg-primary/[0.065] px-5 py-6 @3xl:px-8 @3xl:py-7">
                            <LuggageTrolley />
                            <div className="relative @lg:max-w-[53%]">
                                <div className="flex flex-col gap-x-2 text-sm font-medium text-muted-foreground @3xl:flex-row @3xl:items-center">
                                    <span
                                        className="max-w-full truncate"
                                        title={name}
                                    >
                                        {name}
                                    </span>
                                    {businessDate && (
                                        <span className="whitespace-nowrap">
                                            <span className="hidden @3xl:inline">
                                                ·{' '}
                                            </span>
                                            <DateText value={businessDate} />
                                        </span>
                                    )}
                                </div>
                                <h1 className="mt-2 text-2xl font-semibold tracking-tight @sm:text-3xl @4xl:text-4xl">
                                    {first?.available ? (
                                        <Link
                                            className="group inline-flex flex-wrap items-center gap-x-2"
                                            href={availability}
                                        >
                                            <span className="tabular-nums">
                                                {first.occupancy_percent}%
                                            </span>{' '}
                                            occupied tonight{' '}
                                            <ArrowUpRight className="size-5 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                                        </Link>
                                    ) : night ? (
                                        'No inventory tonight'
                                    ) : (
                                        'Front desk'
                                    )}
                                </h1>
                                {night && (
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        <strong className="font-medium text-foreground">
                                            {night.rooms_free}{' '}
                                            {night.rooms_free === 1
                                                ? 'room'
                                                : 'rooms'}
                                            {night.beds_free !== null && (
                                                <>
                                                    {' '}
                                                    and {night.beds_free}{' '}
                                                    {night.beds_free === 1
                                                        ? 'bed'
                                                        : 'beds'}
                                                </>
                                            )}{' '}
                                            free
                                        </strong>
                                        {first && first.available > 0 && (
                                            <>
                                                {' '}
                                                · {first.sold} of{' '}
                                                {first.available} units sold
                                            </>
                                        )}
                                    </p>
                                )}
                            </div>
                        </div>
                        {metrics.length > 0 && (
                            <div className="grid grid-cols-2 divide-x divide-y border-t @2xl:grid-cols-4 @2xl:divide-y-0">
                                {metrics.map((m) => (
                                    <Link
                                        key={m.label}
                                        href={index(code, {
                                            query: { 'filter[tab]': m.filter },
                                        })}
                                        className="group min-w-0 px-4 py-4 transition-colors hover:bg-muted/50 @max-2xl:even:border-r-0 @max-2xl:nth-last-2:border-b-0 @4xl:px-6"
                                    >
                                        <div className="flex items-center gap-2 text-sm font-medium">
                                            <span
                                                className={
                                                    'size-2 shrink-0 rounded-full ' +
                                                    m.color
                                                }
                                            />
                                            {m.label}
                                            <ChevronRight className="ml-auto hidden size-4 text-muted-foreground group-hover:text-foreground @4xl:block" />
                                        </div>
                                        <span className="mt-1 block text-3xl font-semibold tracking-tight tabular-nums">
                                            {m.value}
                                        </span>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {m.detail}
                                        </p>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </section>
                    <TodayDetails tiles={tiles} todo={todo} />
                </>
            )}
            {tab === 'performance' && performance && (
                <Performance
                    performance={performance}
                    presets={presets ?? []}
                    pickableMonths={pickableMonths ?? []}
                />
            )}
        </div>
    );
}
