import {
    Clock3,
    Globe,
    Shapes,
    Hourglass,
    Building2,
    ReceiptText,
} from 'lucide-react';
import { format, parseISO } from 'date-fns';
import { StatusRing } from '@/components/app/status-ring';
import { ChartCard } from './chart-card';
import { PerformanceTrend } from './performance-trend';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { MoneyText } from '@/components/app/money-text';

import { dashboard } from '@/routes/property';
type Mix = {
    name?: string;
    type?: string;
    nights: number;
    share: number;
    room_total: string;
};
type Point = {
    occupancy_percent: number | null;
    adr: string | null;
    revpar: string | null;
};
export type PerformanceProps = {
    presets: EnumOption[];
    pickableMonths: string[];
    performance: {
        period: {
            from: string;
            to: string;
            previous_from: string;
            previous_to: string;
            preset: string | null;
            month: string | null;
        };
        has_audited_stats: boolean;
        kpis: Point & {
            room_revenue: string | null;
            available_units: number | null;
            sold_units: number | null;
        };
        comparison: {
            occupancy_points: number | null;
            adr_percent: number | null;
            revpar_percent: number | null;
            lead_time_days: number | null;
        };
        trend: (Point & { key: string })[];
        lead_time: {
            average_days: number | null;
            buckets: { label: string; count: number; share: number }[];
        };
        channel_mix: { by_source: Mix[]; by_type: Mix[]; by_company: Mix[] };
    };
};
export function Amount({ value }: { value: string | null }) {
    const { propertyCurrency, currencyDecimals } = usePage().props;
    return value == null ? (
        <>—</>
    ) : (
        <MoneyText
            amount={value}
            currency={propertyCurrency ?? ''}
            decimals={currencyDecimals ?? 2}
        />
    );
}
function delta(value: number | null, unit: string) {
    return value == null
        ? 'No comparison'
        : (value > 0 ? '+' : '') + value + unit;
}
export function Performance({
    performance: p,
    presets,
    pickableMonths,
}: PerformanceProps) {
    const code = usePage().props.currentProperty!.code;
    const {
        period,
        kpis: k,
        comparison: c,
        lead_time: lead,
        channel_mix: mix,
    } = p;

    const [selection, setSelection] = useState<string>();
    const latest = p.trend.findLast(
        (point) =>
            point.occupancy_percent != null ||
            point.adr != null ||
            point.revpar != null,
    )?.key;
    const range = (start: string, end: string) =>
        format(
            parseISO(start),
            start.slice(0, 4) === end.slice(0, 4) ? 'd MMM' : 'd MMM yyyy',
        ) +
        ' – ' +
        format(parseISO(end), 'd MMM yyyy');
    return (
        <div className="grid min-w-0 grid-cols-1 gap-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-muted-foreground">Period</span>
                <nav
                    aria-label="Performance period"
                    className="flex max-w-full flex-wrap gap-px overflow-hidden rounded-lg border bg-border"
                >
                    {presets.map(({ value, label }) => (
                        <Link
                            key={value}
                            href={dashboard(code, {
                                query: { tab: 'performance', period: value },
                            })}
                            aria-current={
                                period.preset === value ? 'page' : undefined
                            }
                            className="flex min-h-9 flex-auto items-center justify-center bg-card px-3 py-2 text-xs font-medium hover:bg-muted focus-visible:outline-offset-[-3px] aria-[current=page]:bg-primary/10 aria-[current=page]:text-primary @lg:text-sm"
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                <EnumSelect
                    aria-label="Choose a month"
                    placeholder="Select month"
                    className="w-40"
                    value={period.month ?? ''}
                    disabled={!pickableMonths.length}
                    options={pickableMonths.map((value) => ({
                        value,
                        label: format(parseISO(value), 'MMM yyyy'),
                    }))}
                    onValueChange={(month) =>
                        router.get(dashboard.url(code), {
                            tab: 'performance',
                            month,
                        })
                    }
                />
            </div>
            <p className="text-muted-foreground">
                <span className="font-medium text-foreground">
                    {range(period.from, period.to)}
                </span>{' '}
                · Compared with{' '}
                {range(period.previous_from, period.previous_to)}
            </p>
            <div className="grid min-w-0 grid-cols-1 gap-4 @3xl:grid-cols-2 @5xl:grid-cols-3">
                {(['occupancy_percent', 'adr', 'revpar'] as const).map(
                    (metric) => (
                        <PerformanceTrend
                            key={metric}
                            performance={p}
                            metric={metric}
                            selection={selection ?? latest}
                            setSelection={setSelection}
                        />
                    ),
                )}
                <Channels
                    title="Channel mix by source"
                    channels={mix.by_source}
                    icon={Globe}
                />
                <Channels
                    title="Channel mix by type"
                    channels={mix.by_type}
                    icon={Shapes}
                />
                <div className="grid content-start gap-4">
                    <ChartCard title="Lead time" icon={Clock3}>
                        <div className="grid gap-2 p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <strong className="text-2xl font-semibold tracking-tight">
                                    {lead.average_days == null
                                        ? 'No bookings'
                                        : lead.average_days === 0
                                          ? 'Same day'
                                          : lead.average_days +
                                            (lead.average_days === 1
                                                ? ' day'
                                                : ' days')}
                                </strong>
                                {c.lead_time_days != null && (
                                    <span className="rounded-full bg-muted px-2 py-1 text-xs">
                                        {delta(c.lead_time_days, ' days')} vs
                                        previous
                                    </span>
                                )}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Average time from booking to arrival, excluding
                                walk-ins.
                            </p>
                        </div>
                    </ChartCard>
                    <ChartCard
                        title="How far ahead guests book"
                        icon={Hourglass}
                    >
                        <div className="p-4">
                            {lead.average_days == null ? (
                                <p className="text-muted-foreground">
                                    No eligible arrivals in this period.
                                </p>
                            ) : (
                                <div
                                    className="relative grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 pb-6 text-xs tabular-nums @md:gap-x-5"
                                    role="group"
                                    aria-label="Share of booked units by time before arrival"
                                >
                                    <div
                                        aria-hidden
                                        className="pointer-events-none absolute inset-x-0 top-0 bottom-6 col-start-2 col-end-3"
                                    >
                                        {[0, 25, 50, 75, 100].map((tick) => (
                                            <div
                                                key={tick}
                                                className={
                                                    'absolute inset-y-0 border-l ' +
                                                    (tick === 0
                                                        ? 'border-muted-foreground/50'
                                                        : 'border-dashed')
                                                }
                                                style={{ left: tick + '%' }}
                                            >
                                                <span className="absolute top-full mt-2 -translate-x-1/2 text-[11px] text-muted-foreground">
                                                    {tick}%
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                    {lead.buckets.map((bucket) => (
                                        <div
                                            className="contents"
                                            key={bucket.label}
                                        >
                                            <div className="py-1.5">
                                                <p className="font-medium">
                                                    {bucket.label}
                                                </p>
                                                <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                    {bucket.count}{' '}
                                                    {bucket.count === 1
                                                        ? 'unit'
                                                        : 'units'}
                                                </p>
                                            </div>
                                            <div
                                                className="relative h-5 rounded-r bg-primary"
                                                style={{
                                                    width: bucket.share + '%',
                                                }}
                                                aria-hidden
                                            />
                                            <strong className="text-right font-semibold">
                                                {bucket.share}%
                                            </strong>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </ChartCard>
                </div>
            </div>
            <div className="grid min-w-0 grid-cols-1 gap-4 @3xl:grid-cols-2">
                <ChartCard title="Room revenue" icon={ReceiptText}>
                    <div className="grid gap-2 p-5">
                        <strong className="text-2xl font-semibold">
                            {k.room_revenue == null ? (
                                'No audited figures'
                            ) : (
                                <Amount value={k.room_revenue} />
                            )}
                        </strong>
                        {k.sold_units != null && (
                            <p className="text-muted-foreground">
                                {k.sold_units} of {k.available_units} units sold
                            </p>
                        )}
                    </div>
                </ChartCard>
                <Channels
                    title="Channel mix by company"
                    channels={mix.by_company}
                    icon={Building2}
                />
            </div>
        </div>
    );
}
function Channels({
    channels,
    title,
    icon,
}: {
    channels: Mix[];
    title: string;
    icon: typeof Globe;
}) {
    const total = channels.reduce((sum, row) => sum + row.nights, 0);
    return (
        <ChartCard title={title} icon={icon}>
            {total ? (
                <div className="grid justify-items-center gap-4 p-4 @sm:p-5">
                    <StatusRing
                        label={total === 1 ? 'Night' : 'Nights'}
                        value={total.toLocaleString()}
                        segments={channels.map((m, i) => ({
                            color: color(i),
                            status: String(i),
                            count: m.nights,
                        }))}
                    />
                    <ul className="max-h-60 w-full min-w-0 divide-y overflow-auto">
                        {channels.map((m, i) => (
                            <li
                                key={i}
                                className="flex flex-wrap items-center justify-between gap-2 py-2.5"
                            >
                                <div className="min-w-0">
                                    <p className="flex items-center gap-2 font-medium wrap-anywhere">
                                        <span
                                            className={
                                                'size-2.5 shrink-0 rounded-full bg-current ' +
                                                color(i)
                                            }
                                        />
                                        {m.name ??
                                            (m.type === 'ota'
                                                ? 'OTA'
                                                : (m.type
                                                      ?.replaceAll('_', ' ')
                                                      .replace(/^./, (x) =>
                                                          x.toUpperCase(),
                                                      ) ?? 'Other'))}
                                    </p>
                                    <p className="mt-1 pl-4 text-xs text-muted-foreground">
                                        {m.nights}{' '}
                                        {m.nights === 1 ? 'night' : 'nights'} ·{' '}
                                        {m.share}%
                                    </p>
                                </div>
                                <span className="text-xs font-medium">
                                    <Amount value={m.room_total} />
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            ) : (
                <p className="p-5 text-muted-foreground">
                    No matching room nights in this period.
                </p>
            )}
        </ChartCard>
    );
}
const colors = [
    'text-primary',
    'text-sky-500',
    'text-amber-500',
    'text-emerald-500',
    'text-violet-500',
    'text-pink-500',
    'text-teal-500',
];
function color(i: number) {
    return colors[i % colors.length];
}
