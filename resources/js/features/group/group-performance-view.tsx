import { router } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type GroupPerformancePayload = {
    from: string;
    to: string;
    properties: {
        code: string;
        name: string;
        currency: string;
        periods: {
            period: string;
            figures: Record<string, string | number | null>;
        }[];
        priorYear: {
            period: string;
            figures: Record<string, string | number | null>;
        }[];
        totals: Record<string, string | number | null>;
    }[];
    totals: {
        currency: string;
        periods: {
            period: string;
            figures: Record<string, string | number | null>;
        }[];
        priorYear: {
            period: string;
            figures: Record<string, string | number | null>;
        }[];
        totals: Record<string, string | number | null>;
    }[];
    excludedProperties: string[];
};

const formatKey = (key: string) =>
    key.replaceAll('_', ' ').replace(/^\w/, (c) => c.toUpperCase());

export function GroupPerformanceView({
    data,
    filters,
    url,
}: {
    data?: GroupPerformancePayload;
    filters: { from: string; to: string };
    url: string;
}) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    function apply(e: React.FormEvent) {
        e.preventDefault();
        router.get(url, { from, to }, { preserveState: true });
    }

    const figureKeys =
        data?.properties[0] !== undefined
            ? Object.keys(data.properties[0].totals)
            : data?.totals[0] !== undefined
              ? Object.keys(data.totals[0].totals)
              : [];

    return (
        <div className="grid gap-6">
            <form
                onSubmit={apply}
                className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            >
                <div className="grid gap-1">
                    <Label htmlFor="grp-from">From</Label>
                    <Input
                        id="grp-from"
                        type="date"
                        value={from}
                        onChange={(e) => setFrom(e.target.value)}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="grp-to">To</Label>
                    <Input
                        id="grp-to"
                        type="date"
                        value={to}
                        onChange={(e) => setTo(e.target.value)}
                    />
                </div>
                <Button type="submit" variant="secondary">
                    Update range
                </Button>
            </form>

            {data && data.excludedProperties.length > 0 && (
                <p className="rounded-lg border bg-muted/30 p-3 text-xs text-muted-foreground">
                    Excluded properties (missing Reports permission or
                    settings): {data.excludedProperties.join(', ')}
                </p>
            )}

            {data && !data.properties.length ? (
                <EmptyState
                    title="No reportable properties"
                    description="You need Reports permission on at least one property in this group."
                />
            ) : data ? (
                <>
                    <section className="grid gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">
                            Totals by currency (never mixed across currencies)
                        </h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                    <tr>
                                        <th className="px-4 py-2.5">
                                            Currency
                                        </th>
                                        {figureKeys.map((k) => (
                                            <th
                                                key={k}
                                                className="px-4 py-2.5 text-right"
                                            >
                                                {formatKey(k)}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y tabular-nums">
                                    {data.totals.map((row) => (
                                        <tr key={row.currency}>
                                            <td className="px-4 py-2.5 font-semibold">
                                                {row.currency}
                                            </td>
                                            {figureKeys.map((k) => (
                                                <td
                                                    key={k}
                                                    className="px-4 py-2.5 text-right"
                                                >
                                                    {row.totals[k] ?? '—'}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="grid gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Property comparison</h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                    <tr>
                                        <th className="px-4 py-2.5">
                                            Property
                                        </th>
                                        <th className="px-4 py-2.5">
                                            Currency
                                        </th>
                                        {figureKeys.map((k) => (
                                            <th
                                                key={k}
                                                className="px-4 py-2.5 text-right"
                                            >
                                                {formatKey(k)}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y tabular-nums">
                                    {data.properties.map((p) => (
                                        <tr key={p.code}>
                                            <td className="px-4 py-2.5 font-medium">
                                                {p.name}{' '}
                                                <span className="font-mono text-xs text-muted-foreground">
                                                    {p.code}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5">
                                                {p.currency}
                                            </td>
                                            {figureKeys.map((k) => (
                                                <td
                                                    key={k}
                                                    className="px-4 py-2.5 text-right"
                                                >
                                                    {p.totals[k] ?? '—'}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </>
            ) : null}
        </div>
    );
}
