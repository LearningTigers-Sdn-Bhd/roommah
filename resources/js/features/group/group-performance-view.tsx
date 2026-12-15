import { router, usePage } from '@inertiajs/react';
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
    currencyTotals: {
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
    monthly = false,
}: {
    monthly?: boolean;
    data?: GroupPerformancePayload;
    filters: { from: string; to: string };
    url: string;
}) {
    const { errors } = usePage().props;
    const [from, setFrom] = useState(
        monthly ? filters.from.slice(0, 7) : filters.from,
    );
    const [to, setTo] = useState(filters.to);
    const [months, setMonths] = useState(() => {
        const start = new Date(filters.from);
        const end = new Date(filters.to);
        return String(
            (end.getUTCFullYear() - start.getUTCFullYear()) * 12 +
                end.getUTCMonth() -
                start.getUTCMonth() +
                1,
        );
    });

    function apply(e: React.FormEvent) {
        e.preventDefault();
        router.get(
            url,
            monthly ? { start_month: from, months } : { from, to },
            { preserveState: true },
        );
    }

    const figureKeys = Object.keys(data?.properties[0]?.totals ?? {}).filter(
        (key) =>
            data?.properties.some((property) => property.totals[key] != null),
    );
    const currencyRows = data?.currencyTotals.flatMap((group) => [
        ...(monthly
            ? group.periods.map((period) => ({
                  label: group.currency + ' · ' + period.period,
                  totals: period.figures,
              }))
            : []),
        { label: group.currency + ' total', totals: group.totals },
    ]);

    return (
        <div className="grid min-w-0 gap-6">
            <form
                onSubmit={apply}
                className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            >
                <div className="grid gap-1">
                    <Label htmlFor="grp-from">
                        {monthly ? 'Start month' : 'From'}
                    </Label>
                    <Input
                        id="grp-from"
                        type={monthly ? 'month' : 'date'}
                        required
                        value={from}
                        onChange={(e) => setFrom(e.target.value)}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="grp-to">{monthly ? 'Months' : 'To'}</Label>
                    <Input
                        id="grp-to"
                        type={monthly ? 'number' : 'date'}
                        min={monthly ? 1 : from}
                        max={monthly ? 24 : undefined}
                        required
                        value={monthly ? months : to}
                        onChange={(e) =>
                            monthly
                                ? setMonths(e.target.value)
                                : setTo(e.target.value)
                        }
                    />
                </div>
                <Button type="submit" variant="secondary">
                    Update range
                </Button>
                {Object.values(errors).map((error) => (
                    <p
                        key={error}
                        role="alert"
                        className="text-sm text-destructive"
                    >
                        {error}
                    </p>
                ))}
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
                    <section className="grid min-w-0 gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Totals by currency</h2>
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
                                    {currencyRows?.map((row) => (
                                        <tr key={row.label}>
                                            <td className="px-4 py-2.5 font-semibold whitespace-nowrap">
                                                {row.label}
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

                    <section className="grid min-w-0 gap-3 rounded-xl border p-5">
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
