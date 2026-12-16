import { Deferred, Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ArrowUpRight, ChevronRight } from 'lucide-react';
import { useInitials } from '@/hooks/use-initials';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    DashboardFinance,
    type CurrencyFinance,
} from '@/features/admin/dashboard-finance';
import {
    DashboardTasks,
    type DashboardTask,
} from '@/features/admin/dashboard-tasks';
import { HotelSkyline } from '@/features/admin/hotel-skyline';
import {
    PropertyGrowth,
    type GrowthMonth,
} from '@/features/admin/property-growth';
import { index as properties } from '@/routes/admin/properties';
import { edit as security } from '@/routes/security';

type Status = App.Enums.Property.PropertyStatus;
type Summary = {
    propertyCount: number;
    statuses: { status: Status; count: number; url: string }[];
    growth: GrowthMonth[];
    recent: {
        property: App.Data.Property.PropertySummaryData;
        change: string;
        at: string;
        url: string;
    }[];
};

const statusStyles = {
    onboarding: { label: 'Onboarding', color: 'text-primary' },
    pending_approval: { label: 'Pending approval', color: 'text-amber-500' },
    live: { label: 'Live', color: 'text-emerald-500' },
    suspended: { label: 'Suspended', color: 'text-rose-500' },
};

function Portfolio({ summary }: { summary: Summary }) {
    const { propertyCount, growth, statuses } = summary;
    const signUps = growth.at(-1)!.signUps;
    const locked = usePage().props.adminRequiresTwoFactor;
    return (
        <section className="overflow-hidden rounded-2xl border bg-card">
            <div className="relative isolate bg-primary/[0.065] px-5 py-6 @3xl:px-8 @3xl:py-8">
                <HotelSkyline />
                <div className="relative w-fit">
                    <h1 className="text-sm font-medium text-muted-foreground">
                        Platform overview
                    </h1>
                    {propertyCount === 0 ? (
                        <div className="mt-2 max-w-sm space-y-3 @lg:w-[40cqw]">
                            <h2 className="text-2xl font-semibold tracking-tight">
                                Your first property
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {locked
                                    ? 'Enable two-factor authentication to start adding properties.'
                                    : 'Open Properties and select New property to start onboarding. Activity and growth will appear here.'}
                            </p>
                            <Button asChild>
                                <Link href={locked ? security() : properties()}>
                                    {locked
                                        ? 'Enable two-factor'
                                        : 'Open properties'}{' '}
                                    <ArrowRight />
                                </Link>
                            </Button>
                        </div>
                    ) : (
                        <>
                            <Link
                                href={properties()}
                                className="group my-2 flex w-fit items-center gap-2 text-3xl font-semibold tracking-tight @3xl:text-4xl"
                            >
                                {propertyCount}{' '}
                                {propertyCount === 1
                                    ? 'property'
                                    : 'properties'}
                                <ArrowUpRight className="size-5 text-primary transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                            </Link>
                            <p className="text-sm text-muted-foreground">
                                <span className="font-medium text-foreground">
                                    {signUps}{' '}
                                    {signUps === 1 ? 'sign-up' : 'sign-ups'}
                                </span>{' '}
                                this month
                            </p>
                        </>
                    )}
                </div>
            </div>
            {propertyCount > 0 && (
                <div className="grid grid-cols-2 divide-x divide-y border-t @2xl:grid-cols-4 @2xl:divide-y-0">
                    {statuses.map(({ status, count, url }) => (
                        <Link
                            key={status}
                            href={url}
                            className="group flex items-center justify-between gap-2 px-4 py-3 transition-colors hover:bg-muted/60 @max-2xl:even:border-r-0 @max-2xl:nth-last-2:border-b-0 @3xl:py-4 @5xl:px-6"
                        >
                            <span className="flex items-center gap-2 text-sm text-muted-foreground">
                                <span
                                    className={`size-2 shrink-0 rounded-full bg-current ${statusStyles[status].color}`}
                                />
                                {statusStyles[status].label}
                            </span>
                            <span className="flex items-center gap-1 text-lg font-semibold tabular-nums">
                                {count}
                                <ChevronRight className="hidden size-4 text-muted-foreground group-hover:text-foreground @5xl:block" />
                            </span>
                        </Link>
                    ))}
                </div>
            )}
        </section>
    );
}

function StatusChart({ summary }: { summary: Summary }) {
    const { statuses, propertyCount } = summary;
    const segments = statuses.filter(({ count }) => count > 0);
    const { count: live, url: liveUrl } = statuses.find(
        ({ status }) => status === 'live',
    )!;
    return (
        <section className="flex min-w-0 flex-col gap-5 p-5 @5xl:p-6">
            <h2 className="text-base font-semibold tracking-tight">
                Property status
            </h2>
            <div className="flex flex-1 flex-wrap items-center justify-center gap-x-6 gap-y-3">
                <div className="relative grid size-32 shrink-0 place-items-center @5xl:size-40">
                    <svg
                        aria-hidden
                        viewBox="0 0 100 100"
                        className="absolute inset-0 -rotate-90 fill-none stroke-current"
                        strokeWidth="13"
                    >
                        {segments.map(({ status, count }, i) => {
                            const start = segments
                                .slice(0, i)
                                .reduce((total, s) => total + s.count, 0);
                            return (
                                <circle
                                    key={status}
                                    cx="50"
                                    cy="50"
                                    r="43"
                                    pathLength={propertyCount}
                                    strokeDasharray={`${count} ${propertyCount}`}
                                    strokeDashoffset={-start}
                                    className={statusStyles[status].color}
                                />
                            );
                        })}
                    </svg>
                    <div className="text-center">
                        <strong className="block text-2xl font-semibold tracking-tight">
                            {Math.round((live / propertyCount) * 100)}%
                        </strong>
                        <span className="text-xs text-muted-foreground">
                            Live
                        </span>
                    </div>
                </div>
                <div className="min-w-36 flex-1 @5xl:max-w-64">
                    {live === propertyCount ? (
                        <div className="space-y-2">
                            <p className="font-medium">
                                {live === 1
                                    ? 'Your property is live'
                                    : `All ${live} properties are live`}
                            </p>
                            <Link
                                href={liveUrl}
                                className="inline-flex items-center gap-1.5 text-sm text-primary hover:underline"
                            >
                                View live properties{' '}
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    ) : (
                        segments.map(({ status, count, url }) => (
                            <Link
                                key={status}
                                href={url}
                                className="flex items-center gap-2 py-2 text-sm hover:underline"
                            >
                                <span
                                    className={`size-2 rounded-full bg-current ${statusStyles[status].color}`}
                                />
                                {statusStyles[status].label}
                                <span className="ml-auto font-medium tabular-nums">
                                    {count}
                                </span>
                            </Link>
                        ))
                    )}
                </div>
            </div>
        </section>
    );
}

function RecentProperties({ recent }: Pick<Summary, 'recent'>) {
    const initials = useInitials();
    return (
        <section className="min-w-0">
            <div className="mb-3 flex items-center justify-between gap-3">
                <h2 className="text-base font-semibold tracking-tight">
                    Recent properties
                </h2>
                <Link
                    href={properties()}
                    className="flex items-center gap-1.5 text-sm font-medium text-primary hover:underline"
                >
                    View all <ArrowRight className="size-4" />
                </Link>
            </div>
            <div className="grid grid-cols-1 gap-3 @2xl:grid-cols-2 @5xl:grid-cols-3 @7xl:gap-4">
                {recent.map(({ property, at, change, url }) => {
                    const status = statusStyles[property.status];
                    return (
                        <Link
                            key={property.code}
                            href={url}
                            className="group flex min-w-0 flex-col justify-between rounded-2xl border bg-card transition-colors hover:border-primary/50 focus-visible:outline-primary"
                        >
                            <div className="flex items-center gap-3 p-4 @5xl:p-5">
                                <span
                                    aria-hidden
                                    className="grid size-11 shrink-0 place-items-center rounded-xl bg-primary/10 text-sm font-semibold text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                                >
                                    {initials(property.name)}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p
                                        className="truncate font-semibold tracking-tight"
                                        title={property.name}
                                    >
                                        {property.name}
                                    </p>
                                    <p className="mt-0.5 font-mono text-xs text-muted-foreground">
                                        {property.code}
                                    </p>
                                </div>
                                <ArrowUpRight className="size-4 shrink-0 text-muted-foreground group-hover:text-primary" />
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-b-2xl border-t bg-muted/35 px-4 py-3 text-xs @5xl:px-5">
                                <span className="flex items-center gap-1.5 font-medium">
                                    <span
                                        className={`size-2 rounded-full bg-current ${status.color}`}
                                    />
                                    {status.label}
                                </span>
                                <span className="text-muted-foreground">
                                    {change === 'went_live'
                                        ? 'Went live'
                                        : 'Signed up'}{' '}
                                    {at && <DateText value={at} />}
                                </span>
                            </div>
                        </Link>
                    );
                })}
            </div>
        </section>
    );
}

export default function Dashboard({
    summary,
    todo,
    finance,
}: {
    summary?: Summary;
    todo?: DashboardTask[];
    finance?: CurrencyFinance[];
}) {
    const { adminRequiresTwoFactor } = usePage().props;
    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-6 py-3 sm:py-5">
            <Head title="Platform overview" />
            <Deferred
                data="summary"
                fallback={<Skeleton className="h-52 rounded-2xl" />}
            >
                {summary && <Portfolio summary={summary} />}
            </Deferred>
            <Deferred
                data="todo"
                fallback={<Skeleton className="h-12 rounded-xl" />}
            >
                {todo && <DashboardTasks tasks={todo} />}
            </Deferred>
            <Deferred
                data="summary"
                fallback={<Skeleton className="h-52 rounded-xl" />}
            >
                {summary && summary.propertyCount > 0 && (
                    <>
                        <div className="grid min-w-0 grid-cols-1 divide-y rounded-2xl border bg-card @3xl:grid-cols-[minmax(0,1.4fr)_minmax(21rem,1fr)] @3xl:divide-x @3xl:divide-y-0">
                            <PropertyGrowth months={summary.growth} />
                            <StatusChart summary={summary} />
                        </div>
                        {adminRequiresTwoFactor === false && (
                            <Deferred
                                data="finance"
                                fallback={
                                    <Skeleton className="h-44 rounded-2xl" />
                                }
                            >
                                {finance && finance.length > 0 && (
                                    <DashboardFinance currencies={finance} />
                                )}
                            </Deferred>
                        )}
                        <RecentProperties recent={summary.recent} />
                    </>
                )}
            </Deferred>
        </div>
    );
}
