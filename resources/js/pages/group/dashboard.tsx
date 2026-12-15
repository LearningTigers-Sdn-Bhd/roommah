import { Deferred, Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Skeleton } from '@/components/ui/skeleton';
import { dashboard as propertyDashboard } from '@/routes/property';

type DashboardRow = {
    property: App.Data.Property.PropertySummaryData;
    currency: string | null;
    alerts: {
        business_date?: string | null;
        alert: { message: string } | null;
    } | null;
    figures: {
        arrivals: { remaining: number; total: number } | null;
        departures: { remaining: number; total: number } | null;
        in_house: number | null;
        tonight: { occupancy_percent: number | null } | null;
    } | null;
};

type Props = {
    group: { id: number; name: string };
    properties: App.Data.Property.PropertySummaryData[];
    dashboard?: DashboardRow[];
};

export default function GroupDashboard({ group, dashboard }: Props) {
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`${group.name} · Group dashboard`} />
            <PageHeader
                title={group.name}
                description="Cross-property operational overview for your authorized properties. Monetary values stay separated per property currency."
            />

            <Deferred data="dashboard" fallback={<Skeleton className="h-64" />}>
                {!dashboard?.length ? (
                    <EmptyState title="No properties in this group" />
                ) : (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {dashboard.map((row) => (
                            <section
                                key={row.property.code}
                                className="grid gap-3 rounded-xl border p-5 text-sm"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <Link
                                            href={propertyDashboard(
                                                row.property.code,
                                            )}
                                            className="text-base font-semibold hover:underline"
                                        >
                                            {row.property.name}
                                        </Link>
                                        <p className="text-xs text-muted-foreground">
                                            {row.property.code}
                                            {row.currency
                                                ? ` · ${row.currency}`
                                                : ''}
                                            {row.alerts?.business_date ? (
                                                <>
                                                    {' '}
                                                    · Business date{' '}
                                                    <DateText
                                                        value={
                                                            row.alerts
                                                                .business_date
                                                        }
                                                    />
                                                </>
                                            ) : null}
                                        </p>
                                    </div>
                                    <StatusBadge
                                        tone={
                                            row.property.status === 'live'
                                                ? 'success'
                                                : 'warning'
                                        }
                                    >
                                        {row.property.status.replaceAll(
                                            '_',
                                            ' ',
                                        )}
                                    </StatusBadge>
                                </div>

                                {row.alerts?.alert?.message && (
                                    <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                                        {row.alerts.alert.message}
                                    </p>
                                )}

                                {row.figures ? (
                                    <dl className="grid grid-cols-2 gap-3 pt-1 sm:grid-cols-4">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Arrivals
                                            </dt>
                                            <dd className="text-lg font-semibold tabular-nums">
                                                {row.figures.arrivals?.total ??
                                                    '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Departures
                                            </dt>
                                            <dd className="text-lg font-semibold tabular-nums">
                                                {row.figures.departures
                                                    ?.total ?? '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                In-house
                                            </dt>
                                            <dd className="text-lg font-semibold tabular-nums">
                                                {row.figures.in_house ?? '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Occupancy
                                            </dt>
                                            <dd className="text-lg font-semibold tabular-nums">
                                                {row.figures.tonight
                                                    ?.occupancy_percent != null
                                                    ? `${row.figures.tonight.occupancy_percent}%`
                                                    : '—'}
                                            </dd>
                                        </div>
                                    </dl>
                                ) : !row.alerts ? (
                                    <p className="text-xs text-muted-foreground">
                                        Ask a property administrator for
                                        permission to view dashboard figures.
                                    </p>
                                ) : null}
                            </section>
                        ))}
                    </div>
                )}
            </Deferred>
        </div>
    );
}
