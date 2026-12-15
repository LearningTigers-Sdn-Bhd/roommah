import { Deferred, Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { PageLinks } from '@/components/app/page-links';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { propertyReports } from '@/routes/group';

type ReportResult = {
    label: string;
    from: string;
    to: string;
    properties: {
        code: string;
        name: string;
        currency: string | null;
        columns: { key: string; label: string }[];
        rows: Record<string, string>[];
        rowCount: number;
    }[];
    excludedProperties: string[];
};

type Props = {
    group: { id: number; name: string };
    report: string;
    reports: string[];
    filters: { from: string; to: string };
    page: number;
    result?: ReportResult;
};

export default function GroupPropertyReports({
    group,
    report,
    reports,
    filters,
    page,
    result,
}: Props) {
    const rowCount = Math.max(
        0,
        ...(result?.properties.map((property) => property.rowCount) ?? []),
    );
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    function apply(e: React.FormEvent) {
        e.preventDefault();
        router.get(
            propertyReports.url(
                { propertyGroup: group.id, report },
                { query: { from, to, page: 1 } },
            ),
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Property reports · ${group.name}`} />
            <PageHeader
                title={result?.label ?? report.replaceAll('-', ' ')}
                description={`${group.name} · Per-property report view`}
            />

            <div className="flex flex-wrap gap-2">
                {reports.map((key) => (
                    <Button
                        key={key}
                        asChild
                        size="sm"
                        variant={key === report ? 'default' : 'outline'}
                    >
                        <Link
                            href={propertyReports(
                                { propertyGroup: group.id, report: key },
                                { query: { from, to } },
                            )}
                        >
                            {key.replaceAll('-', ' ')}
                        </Link>
                    </Button>
                ))}
            </div>

            <form
                onSubmit={apply}
                className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            >
                <div className="grid gap-1">
                    <Label htmlFor="pr-from">From</Label>
                    <Input
                        id="pr-from"
                        type="date"
                        value={from}
                        onChange={(e) => setFrom(e.target.value)}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="pr-to">To</Label>
                    <Input
                        id="pr-to"
                        type="date"
                        value={to}
                        onChange={(e) => setTo(e.target.value)}
                    />
                </div>
                <Button type="submit" variant="secondary">
                    Load report
                </Button>
            </form>

            <Deferred data="result" fallback={<Skeleton className="h-72" />}>
                {result && result.excludedProperties.length > 0 && (
                    <p className="rounded-lg border bg-muted/30 p-3 text-xs text-muted-foreground">
                        Excluded properties:{' '}
                        {result.excludedProperties.join(', ')}
                    </p>
                )}
                {result && !result.properties.length ? (
                    <EmptyState title="No properties eligible for this report" />
                ) : (
                    <div className="grid gap-6">
                        {result?.properties.map((prop) => (
                            <section
                                key={prop.code}
                                className="grid min-w-0 gap-3 rounded-xl border p-5"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="font-semibold">
                                        {prop.name} ({prop.code})
                                        {prop.currency
                                            ? ` · ${prop.currency}`
                                            : ''}
                                    </h2>
                                    <span className="text-xs text-muted-foreground">
                                        {prop.rowCount} rows (page {page})
                                    </span>
                                </div>
                                {!prop.rows.length ? (
                                    <p className="text-sm text-muted-foreground">
                                        No rows on this page.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto rounded-lg border">
                                        <table className="w-full text-left text-xs">
                                            <thead className="border-b bg-muted/40 text-muted-foreground uppercase">
                                                <tr>
                                                    {prop.columns.map((col) => (
                                                        <th
                                                            key={col.key}
                                                            className="px-3 py-2"
                                                        >
                                                            {col.label}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {prop.rows.map((row, idx) => (
                                                    <tr key={idx}>
                                                        {prop.columns.map(
                                                            (col) => (
                                                                <td
                                                                    key={
                                                                        col.key
                                                                    }
                                                                    className="px-3 py-2 whitespace-nowrap"
                                                                >
                                                                    {row[
                                                                        col.key
                                                                    ] ?? '—'}
                                                                </td>
                                                            ),
                                                        )}
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </section>
                        ))}
                    </div>
                )}
                {result && (page > 1 || rowCount > 50) && (
                    <PageLinks
                        pagination={{
                            current_page: page,
                            last_page: Math.ceil(rowCount / 50),
                            total: rowCount,
                        }}
                        href={(next) =>
                            propertyReports.url(
                                { propertyGroup: group.id, report },
                                {
                                    query: {
                                        from: filters.from,
                                        to: filters.to,
                                        page: next,
                                    },
                                },
                            )
                        }
                    />
                )}
            </Deferred>
        </div>
    );
}
