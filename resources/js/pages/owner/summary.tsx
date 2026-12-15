import { Head, router, usePage } from '@inertiajs/react';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { summary } from '@/routes/owner';

type Props = {
    year: number;
    months: {
        month: string;
        nightsOwned: number;
        nightsBlocked: number;
        nightsBooked: number;
        occupancyPercent: number | null;
        amount: string | null;
    }[];
    currentMonth: string;
    showAmounts: boolean;
};

export default function OwnerSummary({
    year,
    months,
    currentMonth,
    showAmounts,
}: Props) {
    const { currentProperty, propertyCurrency } = usePage().props;
    const propertyCode = currentProperty?.code ?? '';
    const currency = propertyCurrency ?? 'MYR';
    const currentYear = Number(currentMonth.slice(0, 4));

    function go(nextYear: number) {
        if (!propertyCode) return;
        router.get(summary.url(propertyCode, { query: { year: nextYear } }));
    }

    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Summary · ${year}`} />
            <PageHeader
                title={`Annual summary · ${year}`}
                description="Monthly owned, blocked and booked nights across your units."
                actions={
                    <div className="flex items-center gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={year <= currentYear - 2}
                            onClick={() => go(year - 1)}
                        >
                            {year - 1}
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={year >= currentYear + 1}
                            onClick={() => go(year + 1)}
                        >
                            {year + 1}
                        </Button>
                    </div>
                }
            />

            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                        <tr>
                            <th className="px-4 py-3">Month</th>
                            <th className="px-4 py-3 text-right">Owned</th>
                            <th className="px-4 py-3 text-right">Blocked</th>
                            <th className="px-4 py-3 text-right">Booked</th>
                            <th className="px-4 py-3 text-right">Occupancy</th>
                            {showAmounts && (
                                <th className="px-4 py-3 text-right">
                                    Room amount
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody className="divide-y tabular-nums">
                        {months.map((m) => (
                            <tr
                                key={m.month}
                                className={
                                    m.month === currentMonth
                                        ? 'bg-primary/5 font-medium'
                                        : ''
                                }
                            >
                                <td className="px-4 py-3">{m.month}</td>
                                <td className="px-4 py-3 text-right">
                                    {m.nightsOwned}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {m.nightsBlocked}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {m.nightsBooked}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {m.occupancyPercent !== null
                                        ? `${m.occupancyPercent}%`
                                        : '—'}
                                </td>
                                {showAmounts && (
                                    <td className="px-4 py-3 text-right">
                                        {m.amount !== null ? (
                                            <MoneyText
                                                amount={m.amount}
                                                currency={currency}
                                                decimals={2}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </main>
    );
}
