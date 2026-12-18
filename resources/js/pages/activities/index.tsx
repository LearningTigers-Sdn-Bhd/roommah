import {
    Session,
    type Props,
    type Slot,
} from '@/features/facilities/activity-session';
import { Head, Link, usePage, router } from '@inertiajs/react';
import { CalendarX2, Compass, Plus, SearchX } from 'lucide-react';
import { usePermissions } from '@/hooks/use-permissions';
import { Button } from '@/components/ui/button';
import { useState } from 'react';
import { DateSteps, shift, dateLabel } from '@/features/front-desk/board';
import { DatePicker } from '@/components/app/date-picker';
import { EnumSelect } from '@/components/app/enum-select';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { index } from '@/routes/activities';
import { index as setup } from '@/routes/settings/activities';
const count = (n: number, word: string) =>
    n + ' ' + word + (n === 1 ? '' : 's');
export default function Activities({
    date,
    view,
    from,
    to,
    today,
    slots,
    activities,
    guides,
    boats,
    canAssign,
}: Props) {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const [filter, setFilter] = useState('all');
    const [selected, setSelected] = useState<Slot | null>(null);
    const [crew, setCrew] = useState(false);
    const code = currentProperty!.code;
    const week = view === 'week';
    const dates = week
        ? Array.from({ length: 7 }, (_, i) => shift(from, i))
        : [date];
    function visit(d: string, mode = view) {
        setSelected(null);
        router.get(
            index.url(code),
            { date: d, view: mode },
            { preserveState: true },
        );
    }
    const needs = (s: Slot) =>
        (s.needsGuide && !s.guideId) || (s.needsBoat && !s.boatId);
    const sessions = slots
        .filter(
            (s) =>
                dates.includes(s.date) &&
                (filter === 'all' || String(s.facilityId) === filter) &&
                (!crew || needs(s)),
        )
        .sort((a, b) => a.startsAt.localeCompare(b.startsAt));
    const active =
        selected &&
        slots.find(
            (s) =>
                s.date === selected.date &&
                s.startsAt === selected.startsAt &&
                s.endsAt === selected.endsAt &&
                s.facilityId === selected.facilityId,
        );
    const filtered = crew || filter !== 'all';
    const manage = can('settings.manage') && !supportAccess;
    const range = week
        ? dateLabel(from) + ' to ' + dateLabel(to)
        : dateLabel(date);
    const empty = !activities.length
        ? {
              icon: Compass,
              title: 'No activities yet',
              description:
                  'Add an activity and its sessions under Products to start taking bookings.',
          }
        : filtered
          ? {
                icon: SearchX,
                title: 'No matching sessions',
                description: 'No sessions fit these filters for ' + range + '.',
            }
          : {
                icon: CalendarX2,
                title: 'No sessions for ' + range,
                description:
                    'Nothing is scheduled for this ' +
                    (week ? 'week' : 'day') +
                    '. Try another date or add sessions to an activity.',
            };
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Activity calendar" />
            <PageHeader
                title="Activity calendar"
                description="Choose a session to see bookings, available places and crew."
                actions={
                    <div className="flex gap-1 rounded-lg bg-muted p-1">
                        {['day', 'week'].map((m) => (
                            <Button
                                key={m}
                                size="sm"
                                className="capitalize"
                                variant={view === m ? 'outline' : 'ghost'}
                                aria-pressed={view === m}
                                onClick={() => visit(date, m)}
                            >
                                {m}
                            </Button>
                        ))}
                    </div>
                }
            />
            <div className="flex flex-wrap items-center gap-1.5">
                <DateSteps
                    inline
                    go={(n) =>
                        visit(n ? shift(date, n * (week ? 7 : 1)) : today)
                    }
                >
                    <DatePicker
                        label="Activity date"
                        value={date}
                        businessDate={today}
                        onValueChange={(d) => d && visit(d)}
                    />
                </DateSteps>
                <EnumSelect
                    aria-label="Activity"
                    className="w-auto max-w-60"
                    value={filter}
                    onValueChange={setFilter}
                    options={[
                        { label: 'All activities', value: 'all' },
                        ...activities.map((a) => ({
                            label: a.name,
                            value: String(a.id),
                        })),
                    ]}
                />
                <Button
                    variant={crew ? 'secondary' : 'outline'}
                    aria-pressed={crew}
                    onClick={() => setCrew(!crew)}
                >
                    Needs crew
                </Button>
                <span className="ml-auto text-sm text-muted-foreground">
                    {count(sessions.length, 'session')} ·{' '}
                    {count(
                        sessions.reduce((sum, s) => sum + s.bookings, 0),
                        'booking',
                    )}
                </span>
            </div>
            {!sessions.length ? (
                <EmptyState
                    icon={empty.icon}
                    title={empty.title}
                    description={empty.description}
                >
                    <div className="flex flex-wrap justify-center gap-2">
                        {filtered && (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    setFilter('all');
                                    setCrew(false);
                                }}
                            >
                                Reset filters
                            </Button>
                        )}
                        {!filtered && !!activities.length && (
                            <>
                                {!dates.includes(today) && (
                                    <Button
                                        variant="outline"
                                        onClick={() => visit(today)}
                                    >
                                        Go to today
                                    </Button>
                                )}
                                {!week && (
                                    <Button
                                        variant="outline"
                                        onClick={() => visit(date, 'week')}
                                    >
                                        See the whole week
                                    </Button>
                                )}
                            </>
                        )}
                        {manage && !filtered && (
                            <Button asChild>
                                <Link href={setup.url(code)}>
                                    <Plus />
                                    {activities.length
                                        ? 'Manage sessions'
                                        : 'Add an activity'}
                                </Link>
                            </Button>
                        )}
                    </div>
                </EmptyState>
            ) : (
                <div className="min-w-0 overflow-x-auto rounded-xl border bg-muted/30">
                    <div
                        className={
                            week
                                ? 'grid min-w-[940px] grid-cols-7 divide-x'
                                : ''
                        }
                    >
                        {dates.map((d) => {
                            const list = sessions.filter((s) => s.date === d);
                            return (
                                <section key={d}>
                                    <button
                                        className={
                                            'w-full border-b px-3 py-3 text-left text-sm font-semibold hover:bg-accent ' +
                                            (d === today
                                                ? 'bg-primary/10 text-primary'
                                                : 'bg-card')
                                        }
                                        onClick={() => visit(d, 'day')}
                                    >
                                        {dateLabel(d)}
                                        {d === today ? ' · Today' : ''}
                                    </button>
                                    <div
                                        className={
                                            week
                                                ? 'grid gap-2 p-2'
                                                : 'grid gap-3 p-3 sm:grid-cols-2 xl:grid-cols-3'
                                        }
                                    >
                                        {!list.length && (
                                            <p className="py-5 text-center text-xs text-muted-foreground">
                                                No sessions
                                            </p>
                                        )}
                                        {list.map((s) => (
                                            <button
                                                key={
                                                    s.facilityId +
                                                    s.startsAt +
                                                    s.endsAt
                                                }
                                                onClick={() => setSelected(s)}
                                                className="grid min-w-0 gap-2 rounded-lg border bg-card p-3 text-left text-xs shadow-xs transition hover:border-primary focus-visible:ring-2 focus-visible:ring-ring"
                                            >
                                                <p className="font-medium text-muted-foreground tabular-nums">
                                                    {s.startsAt} – {s.endsAt}
                                                </p>
                                                <h3 className="text-sm font-semibold wrap-anywhere">
                                                    {s.facility}
                                                </h3>
                                                <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className={
                                                            'h-full rounded-full ' +
                                                            (s.booked >=
                                                            s.capacity
                                                                ? 'bg-amber-500'
                                                                : 'bg-primary')
                                                        }
                                                        style={{
                                                            width:
                                                                Math.min(
                                                                    100,
                                                                    (100 *
                                                                        s.booked) /
                                                                        Math.max(
                                                                            1,
                                                                            s.capacity,
                                                                        ),
                                                                ) + '%',
                                                        }}
                                                    />
                                                </div>
                                                <p>
                                                    {s.booked}/{s.capacity}{' '}
                                                    {s.unit}
                                                    {s.booked >= s.capacity
                                                        ? ' · Full'
                                                        : ''}
                                                </p>
                                                {needs(s) && (
                                                    <span className="text-amber-800 dark:text-amber-300">
                                                        {[
                                                            s.needsGuide &&
                                                                !s.guideId &&
                                                                'Guide needed',
                                                            s.needsBoat &&
                                                                !s.boatId &&
                                                                'Boat needed',
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </span>
                                                )}
                                                {[
                                                    guides.find(
                                                        (g) =>
                                                            g.id === s.guideId,
                                                    )?.name,
                                                    guides.find(
                                                        (g) =>
                                                            g.id ===
                                                            s.boatmanId,
                                                    )?.name,
                                                    boats.find(
                                                        (b) =>
                                                            b.id === s.boatId,
                                                    )?.name,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </button>
                                        ))}
                                    </div>
                                </section>
                            );
                        })}
                    </div>
                </div>
            )}
            {active && (
                <Session
                    s={active}
                    guides={guides}
                    boats={boats}
                    canAssign={
                        canAssign &&
                        !supportAccess &&
                        currentProperty!.status !== 'pending_approval'
                    }
                    close={() => setSelected(null)}
                />
            )}
        </div>
    );
}
