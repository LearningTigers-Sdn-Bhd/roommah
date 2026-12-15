import { memo } from 'react';
import { MoneyText } from '@/components/app/money-text';
import { cn } from '@/lib/utils';

export type CalendarCell = {
    date: string;
    amount: string | null;
    minStay: number | null;
    maxStay: number | null;
    closedToArrival: boolean;
    closedToDeparture: boolean;
    stopSell: boolean;
};

export type CalendarPlanRow = {
    id: number;
    name: string;
    pricingBasis: string;
    derived: boolean;
    followsName: string | null;
    cells: CalendarCell[];
};

export type QueuedCellChange = {
    rate_plan_id: number;
    room_type_id: number;
    date: string;
    amount: string | null;
    min_stay: number | null;
    max_stay: number | null;
    closed_to_arrival: boolean;
    closed_to_departure: boolean;
    stop_sell: boolean;
};

export const RateCalendarRow = memo(function RateCalendarRow({
    roomTypeId,
    plan,
    weekendSet,
    currency,
    decimals,
    canManage,
    queuedMap,
    onSelectCell,
}: {
    roomTypeId: number;
    plan: CalendarPlanRow;
    weekendSet: Set<string>;
    currency: string;
    decimals: number;
    canManage: boolean;
    queuedMap: Record<string, QueuedCellChange>;
    onSelectCell: (
        roomTypeId: number,
        plan: CalendarPlanRow,
        cell: CalendarCell,
    ) => void;
}) {
    return (
        <tr className="hover:bg-muted/20">
            <th
                scope="row"
                className="sticky left-0 z-10 border-r bg-card px-3 py-2 text-left font-normal whitespace-nowrap"
            >
                <span className="font-medium text-foreground">{plan.name}</span>
                {plan.derived && (
                    <span className="ml-1.5 text-[11px] text-muted-foreground">
                        (derived)
                    </span>
                )}
            </th>
            {plan.cells.map((cell) => {
                const key = `${plan.id}|${roomTypeId}|${cell.date}`;
                const queued = queuedMap[key];
                const amount = queued ? queued.amount : cell.amount;
                const stopSell = queued ? queued.stop_sell : cell.stopSell;
                const cta = queued
                    ? queued.closed_to_arrival
                    : cell.closedToArrival;
                const ctd = queued
                    ? queued.closed_to_departure
                    : cell.closedToDeparture;
                const minStay = queued ? queued.min_stay : cell.minStay;
                const isWeekend = weekendSet.has(cell.date);
                const editableCell =
                    canManage && plan.pricingBasis !== 'day_use';

                return (
                    <td
                        key={cell.date}
                        className={cn(
                            'border-r p-0 text-right whitespace-nowrap tabular-nums last:border-r-0',
                            isWeekend && 'bg-muted/30',
                            stopSell && 'bg-destructive/10 text-destructive',
                            queued && 'ring-1 ring-primary ring-inset',
                        )}
                    >
                        {editableCell ? (
                            <button
                                type="button"
                                aria-label={`${plan.name} on ${cell.date}`}
                                className="flex w-full flex-col items-end px-2.5 py-1.5 text-right hover:bg-accent/50 focus-visible:ring-2 focus-visible:outline-none"
                                onClick={() =>
                                    onSelectCell(roomTypeId, plan, cell)
                                }
                            >
                                <span>
                                    {amount !== null ? (
                                        <MoneyText
                                            amount={amount}
                                            currency={currency}
                                            decimals={decimals}
                                        />
                                    ) : (
                                        '—'
                                    )}
                                </span>
                                {(stopSell || cta || ctd || minStay) && (
                                    <span className="text-[10px] text-muted-foreground">
                                        {[
                                            stopSell && 'SS',
                                            cta && 'CTA',
                                            ctd && 'CTD',
                                            minStay && `Min ${minStay}`,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                )}
                            </button>
                        ) : (
                            <div className="px-2.5 py-1.5">
                                {amount !== null ? (
                                    <MoneyText
                                        amount={amount}
                                        currency={currency}
                                        decimals={decimals}
                                    />
                                ) : (
                                    '—'
                                )}
                            </div>
                        )}
                    </td>
                );
            })}
        </tr>
    );
});
