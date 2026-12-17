import { Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    CircleAlert,
    CircleCheck,
    ClipboardCheck,
    Clock3,
} from 'lucide-react';
import { useState } from 'react';

export type DashboardTask = {
    key: string;
    label: string;
    count: number;
    url: string;
    propertyName: string | null;
    propertyCode: string | null;
    daysBehind: number | null;
};

export function DashboardTasks({ tasks }: { tasks: DashboardTask[] }) {
    const [expanded, setExpanded] = useState(false);
    const visible = expanded ? tasks : tasks.slice(0, 4);
    const total = tasks.reduce((sum, task) => sum + task.count, 0);
    return (
        <section className="@container overflow-hidden rounded-2xl border bg-card">
            <div className="flex items-center gap-2 border-b px-4 py-3 sm:px-6">
                <ClipboardCheck
                    aria-hidden
                    className="size-4 text-muted-foreground"
                />
                <h2 className="font-semibold tracking-tight">To-do</h2>
                <span
                    className={`rounded-full px-2 py-0.5 text-xs font-medium ${total ? 'bg-amber-500/10 text-amber-800 dark:text-amber-300' : 'ml-auto bg-emerald-500/10 text-emerald-800 dark:text-emerald-300'}`}
                >
                    {total} pending
                </span>
                {tasks.length > 4 && (
                    <button
                        type="button"
                        aria-expanded={expanded}
                        onClick={() => setExpanded(!expanded)}
                        className="ml-auto cursor-pointer text-sm font-medium text-primary hover:underline"
                    >
                        {expanded ? 'Show less' : 'View all'}
                    </button>
                )}
            </div>
            {!tasks.length ? (
                <CaughtUp />
            ) : (
                <ul className="max-h-80 divide-y overflow-y-auto">
                    {visible.map((task) => {
                        const urgent =
                            task.key === 'audit-overdue' ||
                            task.key === 'channel-errors';
                        return (
                            <li key={`${task.key}:${task.propertyCode}`}>
                                <Link
                                    href={task.url}
                                    className="flex items-center gap-3 px-4 py-3 text-sm hover:bg-muted/50 sm:px-6"
                                >
                                    {urgent ? (
                                        <CircleAlert
                                            className="size-4 shrink-0 text-rose-500"
                                            aria-label="Urgent"
                                        />
                                    ) : (
                                        <Clock3 className="size-4 shrink-0 text-amber-500" />
                                    )}
                                    <span className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-3 gap-y-0.5">
                                        <span className="font-medium">
                                            {task.label}
                                            {task.daysBehind !== null &&
                                                ` ${task.daysBehind} days behind`}
                                        </span>
                                        {task.propertyName && (
                                            <span className="wrap-anywhere text-muted-foreground">
                                                {task.propertyName} ·{' '}
                                                {task.propertyCode}
                                            </span>
                                        )}
                                    </span>
                                    {(!task.propertyCode || task.count > 1) && (
                                        <strong className="font-semibold tabular-nums">
                                            {task.count}
                                        </strong>
                                    )}
                                    <span className="flex items-center gap-1 text-xs font-medium text-primary">
                                        Open{' '}
                                        <ArrowUpRight className="size-3.5" />
                                    </span>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

function CaughtUp() {
    return (
        <div className="flex items-center gap-3 px-4 py-4 sm:px-6 @lg:py-1">
            <span className="grid size-10 shrink-0 place-items-center rounded-full bg-emerald-500/10 text-emerald-700 dark:text-emerald-400">
                <CircleCheck aria-hidden className="size-5" />
            </span>
            <div className="text-sm">
                <p className="font-semibold">You’re all caught up!</p>
                <p className="mt-0.5 text-muted-foreground">
                    Everything looks good. Nothing needs your attention right
                    now.
                </p>
            </div>
            <svg
                aria-hidden
                viewBox="0 0 164 84"
                className="ml-auto hidden h-20 shrink-0 text-primary/70 @lg:block"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.4"
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                <path
                    opacity=".35"
                    d="M9 74q68-2 144 0M28 78h102M16 70h15m101 0h9"
                />
                <g transform="rotate(-8 75 44)">
                    <path
                        d="M51 13h48q4 0 4 5v50q0 5-5 5H51q-5 0-5-5V18q0-5 5-5Z"
                        fill="currentColor"
                        fillOpacity=".08"
                    />
                    <path d="M51 18h47v50H51z" fill="var(--card)" />
                    <path
                        d="M64 19v-7h6a5 5 0 0 1 10 0h6v7z"
                        fill="var(--card)"
                    />
                    <circle cx="75" cy="12" r="1" />
                    {[27, 40, 53].map((y) => (
                        <g key={y} transform={`translate(57 ${y})`}>
                            <path
                                d="M7 0H0v8h8V5M14 2h20m-20 4h14"
                                opacity=".65"
                            />
                            <path d="m2 3 2 2 6-7" strokeWidth="1.9" />
                        </g>
                    ))}
                </g>
                <path d="m103 63 20-38q2-4 6-2t2 6l-21 38-9 6zM103 63l7 4m10-36 8 4m-6-8 8 4m-5 2-17 31M32 36l-6-4m13-3-2-7m-8 22h-7m111 9 6-4m-8 11 9 1" />
            </svg>
        </div>
    );
}
