import { Hourglass, MessageSquareWarning, SprayCan } from 'lucide-react';
import type { GuestRequest } from '@/features/guest-requests/request-table';
import { duration, secondsSince } from '@/lib/time-ago';
import { cn } from '@/lib/utils';

export type Metrics = Record<
    'complaint' | 'housekeeping',
    { median_seconds: number | null; resolved_count: number }
>;

export function RequestMetrics({
    metrics,
    requests,
}: {
    metrics: Metrics;
    requests: GuestRequest[];
}) {
    const waiting = requests
        .filter(({ status }) => status === 'open')
        .map(({ opened_at }) => secondsSince(opened_at));
    const longest = waiting.length ? Math.max(...waiting) : null;
    const usual = (kind: keyof Metrics, label: string) => ({
        label,
        value:
            metrics[kind].median_seconds === null
                ? 'No data yet'
                : duration(metrics[kind].median_seconds),
        note: `${metrics[kind].resolved_count} done in 30 days`,
    });
    const facts = [
        {
            label: 'Longest wait now',
            value: longest === null ? 'Nobody waiting' : duration(longest),
            note: `${waiting.length} not picked up`,
            icon: Hourglass,
            late: longest !== null && longest >= 3600,
        },
        {
            ...usual('housekeeping', 'Housekeeping takes'),
            icon: SprayCan,
            late: false,
        },
        {
            ...usual('complaint', 'Complaints take'),
            icon: MessageSquareWarning,
            late: false,
        },
    ];
    return (
        <dl
            aria-label="How fast requests are handled. Usual times are the median of the last 30 days."
            className="grid gap-2 sm:grid-cols-3"
        >
            {facts.map(({ label, value, note, icon: Icon, late }) => (
                <div
                    key={label}
                    className={cn(
                        'flex min-w-0 items-center gap-3 rounded-xl border bg-card px-4 py-3',
                        late &&
                            'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950',
                    )}
                    suppressHydrationWarning
                >
                    <span
                        className={cn(
                            'rounded-lg p-2',
                            late
                                ? 'bg-amber-200 text-amber-900 dark:bg-amber-900 dark:text-amber-100'
                                : 'bg-primary/10 text-primary',
                        )}
                    >
                        <Icon aria-hidden className="size-4" />
                    </span>
                    <div className="min-w-0">
                        <dt className="truncate text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd
                            className="text-lg leading-6 font-semibold tabular-nums"
                            suppressHydrationWarning
                        >
                            {value}
                        </dd>
                        <dd className="truncate text-xs text-muted-foreground">
                            {note}
                        </dd>
                    </div>
                </div>
            ))}
        </dl>
    );
}
