import {
    CalendarDays,
    ChevronDown,
    CirclePause,
    CirclePlay,
    Eye,
    Headphones,
    HeadphoneOff,
    History,
    Settings2,
    Users,
    Handshake,
    type LucideIcon,
} from 'lucide-react';
import type { OverviewProps } from './property-overview';

type Activity = OverviewProps['overview']['activity'];
type Row = {
    entry: Activity[number];
    views: { at: string; page?: string | null }[];
};
function context(entry: Activity[number]) {
    const reason =
        entry.reason === 'setup_check'
            ? 'Setup check'
            : entry.reason === 'onboarding'
              ? 'Onboarding help'
              : entry.reason === 'support'
                ? 'Support'
                : null;
    const who =
        entry.actor && entry.staff
            ? entry.actor + ' as ' + entry.staff
            : entry.actor;
    return [who, entry.event === 'support.started' ? reason : null]
        .filter(Boolean)
        .join(' · ');
}
function duration(seconds: number) {
    const minutes = Math.floor(seconds / 60);
    return [
        minutes ? minutes + ' min' : '',
        seconds % 60 || !minutes ? (seconds % 60) + ' sec' : '',
    ]
        .filter(Boolean)
        .join(' ');
}
const events: Record<string, [string, LucideIcon]> = {
    'support.expired': ['Support session expired', HeadphoneOff],
    'support.replaced': ['Support session replaced', HeadphoneOff],
    'support.revoked': ['Support access withdrawn', HeadphoneOff],
    'support.started': ['Support session started', Headphones],
    'support.ended': ['Support session ended', HeadphoneOff],
    'support.view-requested': ['Support page view', Eye],
    'property.suspended': ['Property suspended', CirclePause],
    'property.reactivated': ['Property reactivated', CirclePlay],
    'property.went-live': ['Property went live', CirclePlay],
    'property.settings.updated': ['Property settings updated', Settings2],
    'property.partner-assigned': ['Partner assignment updated', Handshake],
};

function timeline(activity: Activity, day: Intl.DateTimeFormat) {
    const groups: { date: string; rows: Row[] }[] = [];
    for (const entry of activity) {
        const { event, at, page } = entry;
        const date = at ? day.format(new Date(at)) : 'Date unavailable';
        if (groups.at(-1)?.date !== date) groups.push({ date, rows: [] });
        const rows = groups[groups.length - 1].rows;
        const previous = rows.at(-1);
        // Keep session boundaries intact and never combine events across calendar days.
        if (
            at &&
            event === 'support.view-requested' &&
            entry.group != null &&
            previous?.entry.group === entry.group &&
            previous.entry.event === event
        )
            previous.views.push({ at, page });
        else rows.push({ entry, views: at ? [{ at, page }] : [] });
    }
    return groups;
}

export function ActivityTimeline({
    activity,
    timeZone,
}: {
    activity: Activity;
    timeZone: string;
}) {
    const day = new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeZone,
    });
    const clock = new Intl.DateTimeFormat('en-GB', {
        timeZone,
        timeStyle: 'short',
    });
    const precise = new Intl.DateTimeFormat('en-GB', {
        timeZone,
        timeStyle: 'medium',
    });
    const groups = timeline(activity, day);
    return (
        <section aria-label="Recent activity">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-semibold">Recent activity</h2>
                {activity.length > 0 && (
                    <span className="text-xs text-muted-foreground">
                        {timeZone.replaceAll('_', ' ')}
                    </span>
                )}
            </div>
            <div className="divide-y rounded-xl border bg-card text-sm">
                {!activity.length && (
                    <p className="p-4 text-muted-foreground">
                        No activity recorded yet.
                    </p>
                )}
                {groups.map(({ date, rows }, dayIndex) => (
                    <div key={dayIndex} className="px-4 py-3">
                        <h3 className="mb-2 flex items-center gap-2 text-xs font-medium text-muted-foreground">
                            <CalendarDays className="size-3.5" aria-hidden />
                            {date}
                        </h3>
                        <ol>
                            {rows.map(({ entry, views }, index) => {
                                const { event, at, page, seconds } = entry;
                                const detail = context(entry);
                                const [label, Icon] = events[event] ?? [
                                    event
                                        .replace(/[._-]+/g, ' ')
                                        .replace(/^./, (c) => c.toUpperCase()),
                                    event.startsWith('staff.')
                                        ? Users
                                        : History,
                                ];
                                const latest = dayIndex === 0 && index === 0;
                                return (
                                    <li
                                        className="group/row relative grid grid-cols-[2.75rem_2rem_minmax(0,1fr)] items-start gap-2 py-1.5 sm:gap-3"
                                        key={index}
                                    >
                                        {at ? (
                                            <time
                                                className="pt-1.5 text-xs text-muted-foreground tabular-nums"
                                                dateTime={at}
                                                title={precise.format(
                                                    new Date(at),
                                                )}
                                            >
                                                {clock.format(new Date(at))}
                                            </time>
                                        ) : (
                                            <span>—</span>
                                        )}
                                        <span className="relative flex justify-center self-stretch after:absolute after:top-8 after:-bottom-3 after:w-px after:bg-border group-last/row:after:hidden">
                                            <span
                                                className={`grid size-8 place-items-center rounded-full ${latest ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'}`}
                                            >
                                                <Icon
                                                    aria-hidden
                                                    className="size-4"
                                                />
                                            </span>
                                        </span>
                                        <div className="min-w-0 self-center wrap-anywhere">
                                            {views.length > 1 ? (
                                                <details className="group/times">
                                                    <summary className="cursor-pointer list-none rounded-md focus-visible:ring-2 focus-visible:ring-ring">
                                                        <span className="flex items-center gap-2 font-medium hover:text-primary">
                                                            {views.length}{' '}
                                                            support page views
                                                            <ChevronDown className="size-4 text-muted-foreground group-open/times:rotate-180 motion-safe:transition-transform" />
                                                        </span>
                                                        {detail && (
                                                            <span className="block text-xs leading-5 text-muted-foreground">
                                                                {detail}
                                                            </span>
                                                        )}
                                                    </summary>
                                                    <ol className="mt-2 divide-y rounded-lg border bg-muted/25 px-3 text-xs">
                                                        {views.map(
                                                            (view, i) => (
                                                                <li
                                                                    className="flex items-center gap-3 py-2"
                                                                    key={i}
                                                                >
                                                                    <time
                                                                        className="text-muted-foreground tabular-nums"
                                                                        dateTime={
                                                                            view.at
                                                                        }
                                                                    >
                                                                        {precise.format(
                                                                            new Date(
                                                                                view.at,
                                                                            ),
                                                                        )}
                                                                    </time>
                                                                    {view.page ??
                                                                        'Support page view'}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ol>
                                                </details>
                                            ) : (
                                                <>
                                                    <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                                                        <span className="font-medium">
                                                            {page
                                                                ? 'Viewed ' +
                                                                  page
                                                                : label}
                                                        </span>
                                                        {seconds != null && (
                                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                                Duration{' '}
                                                                {duration(
                                                                    seconds,
                                                                )}
                                                            </span>
                                                        )}
                                                    </div>
                                                    {detail && (
                                                        <p className="text-xs leading-5 text-muted-foreground">
                                                            {detail}
                                                        </p>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ol>
                    </div>
                ))}
            </div>
        </section>
    );
}
