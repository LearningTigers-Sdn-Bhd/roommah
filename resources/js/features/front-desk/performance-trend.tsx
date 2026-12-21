import { usePage } from '@inertiajs/react';
import { useId } from 'react';
import { format, parseISO } from 'date-fns';
import { BedDouble, Coins, TrendingUp } from 'lucide-react';
import { formatMoney } from '@/lib/format-money';
import { ChartCard } from './chart-card';
import type { PerformanceProps } from './performance';
type Data = PerformanceProps['performance'];
type Metric = 'occupancy_percent' | 'adr' | 'revpar';
const metrics = {
    occupancy_percent: {
        title: 'Occupancy',
        icon: BedDouble,
        description: 'Share of available units sold',
        change: 'occupancy_points',
    },
    adr: {
        title: 'ADR',
        icon: Coins,
        description: 'Average daily rate per paid unit',
        change: 'adr_percent',
    },
    revpar: {
        title: 'RevPAR',
        icon: TrendingUp,
        description: 'Revenue per available unit',
        change: 'revpar_percent',
    },
} as const;
export function PerformanceTrend({
    performance,
    metric,
    selection,
    setSelection,
}: {
    performance: Data;
    metric: Metric;
    selection?: string;
    setSelection: (key: string) => void;
}) {
    const data = performance.trend;
    const { title, icon, description, change } = metrics[metric];
    const delta = performance.comparison[change];
    const kpi = performance.kpis[metric];
    const { propertyCurrency, currencyDecimals } = usePage().props;
    const gradient = useId();
    const percent = metric === 'occupancy_percent';
    const values = data.map((d) =>
        d[metric] == null ? null : Number(d[metric]),
    );
    const peak = Math.max(percent ? 100 : 1, ...values.map((v) => v ?? 0));
    const ceiling = percent && peak === 100 ? 100 : Math.ceil(peak / 4) * 4;
    const floor = Math.min(0, ...values.map((v) => v ?? 0));
    const step = 100 / Math.max(1, data.length);
    const points = data.map((d, i) => {
        const month = d.key.length === 7;
        const date = parseISO(d.key);
        const y =
            values[i] === null
                ? null
                : (100 * (ceiling - values[i])) / (ceiling - floor);
        return {
            key: d.key,
            x: step * (i + 0.5),
            y,
            label: format(date, month ? 'MMM' : 'd MMM'),
            date: format(date, month ? 'MMMM yyyy' : 'd MMM yyyy'),
            value:
                d[metric] == null
                    ? 'No data'
                    : percent
                      ? d[metric] + '%'
                      : formatMoney(
                            String(d[metric]),
                            propertyCurrency ?? '',
                            currencyDecimals ?? 2,
                        ),
        };
    });
    const active = points.find((p) => p.key === selection);
    const runs: (typeof points)[] = [];
    points.forEach((p, i) => {
        if (p.y === null) return;
        if (i === 0 || points[i - 1].y === null) runs.push([]);
        runs[runs.length - 1].push(p);
    });

    return (
        <ChartCard icon={icon} title={title}>
            <div className="grid gap-1 px-4 pt-4">
                <p className="text-xs text-muted-foreground">{description}</p>
                <div className="flex flex-wrap items-center gap-2">
                    <strong className="text-2xl font-semibold tracking-tight tabular-nums">
                        {kpi == null
                            ? 'No data'
                            : percent
                              ? kpi + '%'
                              : formatMoney(
                                    String(kpi),
                                    propertyCurrency ?? '',
                                    currencyDecimals ?? 2,
                                )}
                    </strong>
                    {kpi != null && (
                        <span
                            className={
                                'rounded-full px-2 py-1 text-xs font-medium ' +
                                (!delta
                                    ? 'bg-muted text-muted-foreground'
                                    : delta > 0
                                      ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                      : 'bg-rose-500/10 text-rose-700 dark:text-rose-300')
                            }
                        >
                            {delta == null
                                ? 'No comparison'
                                : delta === 0
                                  ? 'No change'
                                  : (delta > 0 ? '+' : '') +
                                    delta +
                                    (percent ? ' pts' : '%')}
                        </span>
                    )}
                </div>
            </div>
            {!runs.length ? (
                <div className="grid min-h-48 place-content-center gap-2 p-5 text-center">
                    <p className="font-medium">
                        {performance.has_audited_stats && metric === 'adr'
                            ? 'No paid nights'
                            : 'No audited figures'}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {performance.has_audited_stats
                            ? 'No rate is available for this period.'
                            : 'Figures appear after night audit closes each day.'}
                    </p>
                </div>
            ) : (
                <div className="px-4 pb-4">
                    <p
                        className="mt-1 mb-5 text-xs text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {active
                            ? active.date + ' · ' + active.value
                            : 'No figures for this date'}
                    </p>
                    <div className="relative mt-4 mr-1 mb-7 ml-10 h-32">
                        {[0, 1, 2, 3, 4].map((i) => (
                            <div
                                key={i}
                                className="absolute inset-x-0 border-t border-dashed"
                                style={{ top: i * 25 + '%' }}
                            >
                                <span className="absolute right-full mr-2 -translate-y-1/2 text-xs text-muted-foreground tabular-nums">
                                    {Intl.NumberFormat('en', {
                                        notation: 'compact',
                                        maximumFractionDigits: 2,
                                    }).format(
                                        ceiling - ((ceiling - floor) * i) / 4,
                                    )}
                                    {percent ? '%' : ''}
                                </span>
                            </div>
                        ))}
                        <svg
                            aria-hidden
                            viewBox="0 0 100 100"
                            preserveAspectRatio="none"
                            className="pointer-events-none absolute inset-0 size-full overflow-visible text-primary"
                        >
                            <defs>
                                <linearGradient
                                    id={gradient}
                                    x1="0"
                                    y1="0"
                                    x2="0"
                                    y2="1"
                                >
                                    <stop
                                        stopColor="currentColor"
                                        stopOpacity=".2"
                                    />
                                    <stop
                                        offset="1"
                                        stopColor="currentColor"
                                        stopOpacity=".015"
                                    />
                                </linearGradient>
                            </defs>
                            {runs.map((run) => {
                                const line =
                                    'M' +
                                    run.map((p) => p.x + ',' + p.y).join(' L');
                                return (
                                    <g key={run[0].key}>
                                        <path
                                            d={
                                                line +
                                                ' L' +
                                                run.at(-1)!.x +
                                                ',100 L' +
                                                run[0].x +
                                                ',100 Z'
                                            }
                                            fill={'url(#' + gradient + ')'}
                                        />
                                        <path
                                            d={line}
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2.5"
                                            strokeLinejoin="round"
                                            vectorEffect="non-scaling-stroke"
                                        />
                                    </g>
                                );
                            })}
                        </svg>
                        {points.map((p, i) => (
                            <button
                                type="button"
                                key={p.key}
                                aria-label={p.date + ' · ' + p.value}
                                aria-pressed={active === p}
                                onFocus={() => setSelection(p.key)}
                                onMouseEnter={() => setSelection(p.key)}
                                onClick={() => setSelection(p.key)}
                                className="group absolute inset-y-0 cursor-pointer focus-visible:outline-primary"
                                style={{
                                    left: step * i + '%',
                                    width: step + '%',
                                }}
                            >
                                {active === p && (
                                    <span className="absolute inset-y-0 left-1/2 border-l border-dashed border-primary/50" />
                                )}
                                {p.y != null && (
                                    <span
                                        className="absolute left-1/2 size-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-primary bg-card group-aria-pressed:size-2.5 group-aria-pressed:bg-primary group-aria-pressed:ring-4 group-aria-pressed:ring-primary/15"
                                        style={{ top: p.y + '%' }}
                                    />
                                )}
                                {i % Math.ceil(points.length / 5) === 0 && (
                                    <span className="absolute top-full left-1/2 mt-2 -translate-x-1/2 text-[10px] whitespace-nowrap text-muted-foreground">
                                        {p.label}
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>
                </div>
            )}
        </ChartCard>
    );
}
