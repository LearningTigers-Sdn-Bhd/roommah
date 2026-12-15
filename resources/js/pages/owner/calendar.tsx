import { Head, router, usePage } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { calendar } from '@/routes/owner';

type Props = {
    month: string;
    days: string[];
    rows: {
        roomId: number;
        roomNumber: string;
        roomTypeName: string;
        cells: { date: string; state: string }[];
    }[];
    today: string;
};

function shiftMonth(month: string, delta: number): string {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(Date.UTC(y, m - 1 + delta, 1));
    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
}

const cellStyle = (state: string) => {
    if (state === 'booked')
        return 'bg-emerald-600/85 text-white dark:bg-emerald-500/80';
    if (state === 'free') return 'bg-muted/30 text-muted-foreground';
    if (state === 'not_owned') return 'bg-transparent text-muted-foreground/30';
    return 'bg-amber-400/70 text-amber-950 dark:bg-amber-500/50 dark:text-amber-50';
};

export default function OwnerCalendar({ month, days, rows, today }: Props) {
    const propertyCode = usePage().props.currentProperty?.code ?? '';

    function go(nextMonth: string) {
        if (!propertyCode) return;
        router.get(calendar.url(propertyCode, { query: { month: nextMonth } }));
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Calendar · ${month}`} />
            <PageHeader
                title={`Unit calendar · ${month}`}
                description="Read-only occupancy calendar for your owned units."
                actions={
                    <div className="flex items-center gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={
                                month <= shiftMonth(today.slice(0, 7), -24)
                            }
                            onClick={() => go(shiftMonth(month, -1))}
                        >
                            Previous month
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => go(today.slice(0, 7))}
                        >
                            Today
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={
                                month >= shiftMonth(today.slice(0, 7), 12)
                            }
                            onClick={() => go(shiftMonth(month, 1))}
                        >
                            Next month
                        </Button>
                    </div>
                }
            />

            <div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
                <span className="flex items-center gap-1.5">
                    <span className="inline-block size-3 rounded bg-emerald-600/85" />
                    Booked
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="inline-block size-3 rounded border bg-muted/30" />
                    Free
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="inline-block size-3 rounded bg-amber-400/70" />
                    Blocked or owner stay
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="inline-block size-3 rounded border border-dashed" />
                    Outside ownership dates
                </span>
            </div>

            {!rows.length ? (
                <EmptyState
                    title="No units owned in this month"
                    description="Try navigating to a month within your unit ownership dates."
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full border-collapse text-xs">
                        <thead className="border-b bg-muted/40">
                            <tr>
                                <th className="sticky left-0 z-10 bg-background px-3 py-2 text-left font-medium">
                                    Unit
                                </th>
                                {days.map((day) => (
                                    <th
                                        key={day}
                                        className={`min-w-8 px-1 py-2 text-center font-medium tabular-nums ${
                                            day === today
                                                ? 'bg-primary/15 text-primary'
                                                : ''
                                        }`}
                                    >
                                        {day.slice(8)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {rows.map((row) => (
                                <tr key={row.roomId}>
                                    <td className="sticky left-0 z-10 border-r bg-background px-3 py-2 font-medium whitespace-nowrap">
                                        {row.roomNumber}
                                        <span className="ml-1.5 text-[11px] font-normal text-muted-foreground">
                                            {row.roomTypeName}
                                        </span>
                                    </td>
                                    {row.cells.map((cell) => (
                                        <td
                                            key={cell.date}
                                            title={`${row.roomNumber} · ${cell.date}: ${cell.state.replaceAll('_', ' ')}`}
                                            className={`border-l px-1 py-2 text-center ${cellStyle(cell.state)}`}
                                        >
                                            {cell.state === 'booked'
                                                ? 'B'
                                                : cell.state === 'free'
                                                  ? '·'
                                                  : cell.state === 'not_owned'
                                                    ? ''
                                                    : '×'}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
