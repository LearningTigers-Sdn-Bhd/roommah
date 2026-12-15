import { Head, Deferred, Link } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { Skeleton } from '@/components/ui/skeleton';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
type Summary = {
    propertyCount: number;
    statuses: { status: string; count: number; url: string }[];
    growth: { month: string; signUps: number; goLives: number }[];
    recent: {
        property: App.Data.Property.PropertySummaryData;
        change: string;
        at: string;
        url: string;
    }[];
};
type Task = {
    key: string;
    label: string;
    count: number;
    url: string | null;
    propertyCode: string | null;
};
export default function Dashboard({
    summary,
    todo,
}: {
    summary?: Summary;
    todo?: Task[];
}) {
    return (
        <main className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Platform overview" />
            <PageHeader
                title="Platform overview"
                description="Property activity and operational follow-up"
            />
            <Deferred data="summary" fallback={<Skeleton className="h-72" />}>
                {summary && (
                    <>
                        <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                            <div className="rounded-xl bg-slate-900 p-4 text-sm text-white dark:bg-slate-800">
                                Properties
                                <p className="mt-2 text-3xl font-semibold">
                                    {summary.propertyCount}
                                </p>
                            </div>
                            {summary.statuses.map((s) => (
                                <Link
                                    href={s.url}
                                    key={s.status}
                                    className="rounded-xl border bg-card p-4 text-sm capitalize hover:border-primary"
                                >
                                    {s.status.replaceAll('_', ' ')}
                                    <p className="mt-2 text-3xl font-semibold">
                                        {s.count}
                                    </p>
                                </Link>
                            ))}
                        </div>
                        <div className="grid min-w-0 gap-4 lg:grid-cols-2">
                            <section className="rounded-xl border p-5">
                                <h2 className="mb-3 font-semibold">
                                    Growth · Malaysia time
                                </h2>
                                <table className="w-full text-right text-sm tabular-nums">
                                    <thead>
                                        <tr>
                                            <th className="text-left">Month</th>
                                            <th>Sign-ups</th>
                                            <th>Go-lives</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {summary.growth.map((g) => (
                                            <tr
                                                key={g.month}
                                                className="border-t"
                                            >
                                                <td className="py-2 text-left">
                                                    {g.month}
                                                </td>
                                                <td>{g.signUps}</td>
                                                <td className="font-medium text-emerald-700 dark:text-emerald-300">
                                                    {g.goLives}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                            <section className="min-w-0 divide-y rounded-xl border p-5">
                                <h2 className="pb-3 font-semibold">
                                    Recent changes
                                </h2>
                                {summary.recent.map((r) => (
                                    <Link
                                        key={r.property.code}
                                        href={r.url}
                                        className="flex flex-wrap justify-between gap-1 py-3 text-sm wrap-anywhere hover:underline"
                                    >
                                        <strong>{r.property.name}</strong>
                                        <span>
                                            {r.change === 'went_live'
                                                ? 'Went live'
                                                : 'Signed up'}{' '}
                                            ·{' '}
                                            {r.at && <DateText value={r.at} />}
                                        </span>
                                    </Link>
                                ))}
                                {!summary.recent.length && (
                                    <EmptyState title="No property activity yet" />
                                )}
                            </section>
                        </div>
                    </>
                )}
            </Deferred>
            <section className="grid gap-3">
                <h2 className="font-semibold">Needs attention</h2>
                <Deferred data="todo" fallback={<Skeleton className="h-24" />}>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {todo?.length === 0 && (
                            <EmptyState title="No open tasks" />
                        )}
                        {todo?.map((t) => {
                            const label = (
                                <span className="flex justify-between gap-3 rounded-lg border p-4 text-sm">
                                    {t.label} {t.propertyCode}
                                    <strong>{t.count}</strong>
                                </span>
                            );
                            const key = t.key + t.propertyCode;
                            return t.url ? (
                                <Link
                                    key={key}
                                    className="hover:bg-muted"
                                    href={t.url}
                                >
                                    {label}
                                </Link>
                            ) : (
                                <div key={key}>{label}</div>
                            );
                        })}
                    </div>
                </Deferred>
            </section>
        </main>
    );
}
