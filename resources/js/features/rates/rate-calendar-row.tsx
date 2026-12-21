import { getISODay, parseISO } from 'date-fns';
import { Inclusions, type Inclusion } from './calendar-tools';
import {
    Popover,
    PopoverTrigger,
    PopoverContent,
} from '@/components/ui/popover';
import { memo } from 'react';
import { moneyValue } from '@/lib/format-money';
import { cn } from '@/lib/utils';

type AdultPrice = { adults: number; amount: string };
export type CalendarCell = {
    date: string;
    amount: string | null;
    minStay: number | null;
    maxStay: number | null;
    closedToArrival: boolean;
    closedToDeparture: boolean;
    stopSell: boolean;
    occupancy: AdultPrice[];
    hours: { hours: number; amount: string }[];
};

export type CalendarPlanRow = {
    id: number;
    name: string;
    pricingBasis: string;
    derived: boolean;
    fixedNights: number | null;
    packageUnit: string | null;
    arrivalDays: number[];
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
    dayUse: boolean;
    occupancy: AdultPrice[];
};

export const RateCalendarRow = memo(function RateCalendarRow({
    dates,
    inclusions,
    roomTypeName,
    today,
    roomTypeId,
    plan,
    weekendSet,
    currency,
    decimals,
    showRoom,
    queuedMap,
    onSelectCell,
}: {
    dates: string[];
    inclusions?: Inclusion[];
    roomTypeName: string;
    today: string;
    roomTypeId: number;
    plan: CalendarPlanRow;
    weekendSet: Set<string>;
    currency: string;
    decimals: number;
    showRoom: boolean;
    queuedMap: Record<string, QueuedCellChange>;
    onSelectCell?: (
        roomTypeId: number,
        plan: CalendarPlanRow,
        cell: CalendarCell,
    ) => void;
}) {
    const byDate = new Map(plan.cells.map((cell) => [cell.date, cell]));
    const dayUse = plan.pricingBasis === 'day_use';
    const isPackage = plan.pricingBasis === 'package';
    const description = dayUse
        ? 'Day use · hourly'
        : isPackage
          ? `${plan.fixedNights} ${plan.fixedNights === 1 ? 'night' : 'nights'} · ${plan.packageUnit === 'per_room' ? 'per room' : 'per adult'}`
          : plan.pricingBasis === 'per_guest'
            ? 'Per guest'
            : plan.pricingBasis === 'per_bed'
              ? 'Per bed'
              : null;
    return (
        <tr className="group">
            <th
                scope="row"
                className="sticky left-0 z-10 border-r bg-card px-3 py-2 text-left font-normal wrap-anywhere group-hover:bg-muted"
            >
                <div className="flex items-center gap-1">
                    <span className="min-w-0 font-medium text-foreground">
                        {showRoom ? roomTypeName : plan.name}
                    </span>
                    {inclusions && (
                        <Inclusions
                            id={plan.id}
                            name={plan.name}
                            items={inclusions}
                        />
                    )}
                </div>
                {description && (
                    <span className="block text-[11px] text-muted-foreground">
                        {description}
                    </span>
                )}
                {plan.derived && (
                    <span className="block text-[11px] text-muted-foreground">
                        {plan.followsName
                            ? `Follows ${plan.followsName}`
                            : 'Derived rate'}
                    </span>
                )}
            </th>
            {dates.map((date) => {
                const cell = byDate.get(date) ?? {
                    date,
                    amount: null,
                    minStay: null,
                    maxStay: null,
                    closedToArrival: false,
                    closedToDeparture: false,
                    stopSell: false,
                    occupancy: [],
                    hours: [],
                };
                const blocked =
                    isPackage &&
                    plan.arrivalDays.length > 0 &&
                    !plan.arrivalDays.includes(getISODay(parseISO(date)));
                const key = `${plan.id}|${roomTypeId}|${cell.date}`;
                const queued = queuedMap[key];
                const amount = queued?.amount ?? cell.amount;
                const stopSell = queued ? queued.stop_sell : cell.stopSell;
                const cta = queued
                    ? queued.closed_to_arrival
                    : cell.closedToArrival;
                const ctd = queued
                    ? queued.closed_to_departure
                    : cell.closedToDeparture;
                const minStay = queued ? queued.min_stay : cell.minStay;
                const isWeekend = weekendSet.has(cell.date);
                const editableCell = onSelectCell;

                const maxStay = queued ? queued.max_stay : cell.maxStay;
                const rules = [
                    stopSell && 'Stop sell',
                    (blocked || cta) && 'No arrivals',
                    ctd && 'No departures',
                    minStay && `Min ${minStay}`,
                    maxStay && `Max ${maxStay}`,
                ]
                    .filter(Boolean)
                    .join(' · ');
                const content = (
                    <>
                        <span className="font-medium">
                            {amount === null ? (
                                <span className="font-normal text-muted-foreground">
                                    No rate
                                </span>
                            ) : (
                                (dayUse ? 'From ' : '') +
                                moneyValue(amount, decimals)
                            )}
                        </span>
                        {(queued?.occupancy ?? cell.occupancy).length > 0 && (
                            <span className="text-[11px] text-muted-foreground">
                                By adults
                            </span>
                        )}
                        {rules && (
                            <span
                                className={cn(
                                    'text-[11px] leading-tight text-muted-foreground',
                                    stopSell && 'font-medium text-destructive',
                                )}
                            >
                                {rules}
                            </span>
                        )}
                        {queued && (
                            <span className="text-[10px] font-medium text-primary">
                                Unsaved
                            </span>
                        )}
                    </>
                );
                const layout =
                    'flex min-h-12 w-full flex-col items-center justify-center gap-0.5 px-2 py-2 text-center';
                return (
                    <td
                        key={cell.date}
                        className={cn(
                            'h-px border-r p-0 tabular-nums group-hover:bg-muted/40 last:border-r-0',
                            isWeekend && 'bg-muted/35',
                            cell.date === today && 'bg-primary/5',
                            stopSell && 'bg-destructive/5',
                            queued &&
                                'bg-primary/10 ring-1 ring-primary ring-inset',
                        )}
                    >
                        {editableCell ? (
                            <button
                                type="button"
                                className={cn(
                                    layout,
                                    'h-full cursor-pointer hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset',
                                )}
                                onClick={() =>
                                    editableCell(roomTypeId, plan, cell)
                                }
                            >
                                <span className="sr-only">
                                    {roomTypeName}, {plan.name}, {cell.date},{' '}
                                    {currency}{' '}
                                </span>
                                {content}
                            </button>
                        ) : cell.hours.length || cell.occupancy.length ? (
                            <Popover>
                                <PopoverTrigger asChild>
                                    <button
                                        type="button"
                                        className={cn(
                                            layout,
                                            'cursor-pointer hover:bg-muted',
                                        )}
                                    >
                                        <span className="sr-only">
                                            {roomTypeName}, {plan.name},{' '}
                                            {cell.date} details
                                        </span>
                                        {content}
                                    </button>
                                </PopoverTrigger>
                                <PopoverContent className="space-y-2 text-sm">
                                    <p className="font-medium">
                                        {plan.name} · {roomTypeName}
                                    </p>
                                    {cell.hours.map((h) => (
                                        <p key={h.hours}>
                                            {h.hours} hours · {currency}{' '}
                                            {moneyValue(h.amount, decimals)}
                                        </p>
                                    ))}
                                    {cell.occupancy.map((o) => (
                                        <p key={o.adults}>
                                            {o.adults}{' '}
                                            {o.adults === 1
                                                ? 'adult'
                                                : 'adults'}{' '}
                                            · {currency}{' '}
                                            {moneyValue(o.amount, decimals)}
                                        </p>
                                    ))}
                                </PopoverContent>
                            </Popover>
                        ) : (
                            <div className={layout}>{content}</div>
                        )}
                    </td>
                );
            })}
        </tr>
    );
});
