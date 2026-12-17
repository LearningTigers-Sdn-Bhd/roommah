import { format, parseISO } from 'date-fns';
import { useState } from 'react';

export type GrowthMonth = { month: string; signUps: number; goLives: number };

const series = [
    { key: 'signUps', label: 'Sign-ups', color: 'text-primary' },
    {
        key: 'goLives',
        label: 'Go-lives',
        color: 'text-[color:color-mix(in_oklab,var(--primary)_25%,var(--chart-2))]',
    },
] as const;

export function PropertyGrowth({ months }: { months: GrowthMonth[] }) {
    const [period, setPeriod] = useState(6);
    const [selection, setSelection] = useState<string>();
    const visible = months.slice(-period);
    const current =
        visible.find((m) => m.month === selection) ??
        visible[visible.length - 1];
    const peak = Math.max(
        ...visible.map((m) => Math.max(m.signUps, m.goLives)),
    );
    return (
        <section className="@container min-w-0 p-5 @5xl:p-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold tracking-tight">
                    Property growth
                </h2>
                <div
                    role="group"
                    aria-label="Growth period"
                    className="flex gap-1 rounded-lg bg-muted p-1 text-xs font-medium"
                >
                    {[3, 6].map((n) => (
                        <button
                            key={n}
                            type="button"
                            aria-pressed={period === n}
                            aria-label={`Last ${n} months`}
                            onClick={() => {
                                setPeriod(n);
                                setSelection(undefined);
                            }}
                            className="cursor-pointer rounded-md px-3 py-1.5 text-muted-foreground hover:text-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-xs"
                        >
                            {n}M
                        </button>
                    ))}
                </div>
            </div>
            <div className="mt-4 grid items-center gap-5 @lg:grid-cols-[auto_1fr] @lg:gap-8">
                <div aria-live="polite" aria-atomic="true">
                    <p className="text-sm font-medium">
                        {format(parseISO(current.month), 'MMMM yyyy')}
                    </p>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        Malaysia time
                    </p>
                    <dl className="mt-3 flex flex-wrap gap-x-6 gap-y-3 @lg:grid @lg:gap-2">
                        {series.map(({ key, label, color }) => (
                            <div
                                key={key}
                                className="flex items-center justify-between gap-3"
                            >
                                <dt className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                    <span
                                        className={`w-4 border-t-2 border-current ${key === 'goLives' ? 'border-dashed' : ''} ${color}`}
                                    />
                                    {label}
                                </dt>
                                <dd className="text-xl font-semibold tabular-nums">
                                    {current[key]}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
                {peak === 0 ? (
                    <p className="grid min-h-32 place-items-center rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">
                        No sign-ups or go-lives in the last {period} months.
                    </p>
                ) : (
                    <div
                        role="group"
                        aria-label="Select a month to see exact counts"
                        className="relative flex h-40 min-w-0"
                    >
                        <div
                            aria-hidden
                            className="pointer-events-none absolute inset-x-0 top-3 bottom-8 flex flex-col justify-between"
                        >
                            {[0, 1, 2, 3].map((n) => (
                                <div
                                    key={n}
                                    className="border-t border-dashed last:border-solid"
                                />
                            ))}
                        </div>
                        <svg
                            aria-hidden
                            className="pointer-events-none absolute top-3 h-[calc(100%-2.75rem)] w-full overflow-visible"
                            viewBox="0 0 100 100"
                            preserveAspectRatio="none"
                            fill="none"
                        >
                            {series.map(({ key, color }) => (
                                <polyline
                                    key={key}
                                    className={color}
                                    stroke="currentColor"
                                    strokeWidth={key === 'signUps' ? 3 : 2}
                                    strokeDasharray={
                                        key === 'goLives' ? '5 5' : undefined
                                    }
                                    strokeLinejoin="round"
                                    vectorEffect="non-scaling-stroke"
                                    points={visible
                                        .map(
                                            (m, i) =>
                                                `${((i + 0.5) * 100) / visible.length},${100 - (m[key] * 100) / peak}`,
                                        )
                                        .join(' ')}
                                />
                            ))}
                        </svg>
                        {visible.map((month) => {
                            const date = parseISO(month.month);
                            return (
                                <button
                                    type="button"
                                    key={month.month}
                                    aria-label={`${format(date, 'MMMM yyyy')}: ${month.signUps} sign-ups, ${month.goLives} go-lives`}
                                    aria-pressed={current.month === month.month}
                                    onClick={() => setSelection(month.month)}
                                    className="relative min-w-0 flex-1 cursor-pointer rounded-lg text-xs text-muted-foreground hover:bg-muted/30 aria-pressed:bg-primary/[0.06] aria-pressed:font-semibold aria-pressed:text-primary"
                                >
                                    <span className="absolute inset-x-0 top-3 bottom-8">
                                        {series.map(({ key, color }) => (
                                            <span
                                                key={key}
                                                className={`absolute left-1/2 -translate-x-1/2 translate-y-1/2 rounded-full bg-current ${key === 'signUps' ? 'size-2.5' : 'size-1.5'} ${color}`}
                                                style={{
                                                    bottom: `${(month[key] * 100) / peak}%`,
                                                }}
                                            />
                                        ))}
                                    </span>
                                    <time
                                        dateTime={month.month}
                                        className="absolute inset-x-0 bottom-2"
                                    >
                                        {format(date, 'MMM')}
                                    </time>
                                </button>
                            );
                        })}
                    </div>
                )}
            </div>
        </section>
    );
}
