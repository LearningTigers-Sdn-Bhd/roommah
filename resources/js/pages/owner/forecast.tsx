import { Head } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';

type Props = {
    months: {
        month: string;
        current: boolean;
        nights: number;
        revenue: string;
        costs: string;
        net: string;
        ownerAmount: string;
    }[];
    currency: string;
};

export default function OwnerForecast({ months, currency }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="12-month forecast" />
            <PageHeader
                title="12-month forecast"
                description="Live server projection of upcoming months based on confirmed bookings and configured costs. Not a final statement."
            />

            {!months.length ? (
                <EmptyState title="No forecast data available" />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Month</th>
                                <th className="px-4 py-3 text-right">Nights</th>
                                <th className="px-4 py-3 text-right">
                                    Revenue
                                </th>
                                <th className="px-4 py-3 text-right">Costs</th>
                                <th className="px-4 py-3 text-right">Net</th>
                                <th className="px-4 py-3 text-right">
                                    Projected owner share
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y tabular-nums">
                            {months.map((m) => (
                                <tr
                                    key={m.month}
                                    className={
                                        m.current
                                            ? 'bg-primary/5 font-medium'
                                            : ''
                                    }
                                >
                                    <td className="px-4 py-3">
                                        {m.month}{' '}
                                        {m.current && (
                                            <StatusBadge tone="neutral">
                                                Current
                                            </StatusBadge>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {m.nights}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <MoneyText
                                            amount={m.revenue}
                                            currency={currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <MoneyText
                                            amount={m.costs}
                                            currency={currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <MoneyText
                                            amount={m.net}
                                            currency={currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold">
                                        <MoneyText
                                            amount={m.ownerAmount}
                                            currency={currency}
                                            decimals={2}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </main>
    );
}
