import { Pin, PinOff } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Hint } from '@/components/app/hint';
import { type RefObject, useMemo, useState } from 'react';
import { format, getISODay, parseISO } from 'date-fns';
import { cn } from '@/lib/utils';
import { InventoryRow, type Inventory } from './calendar-inventory';
import {
    RateCalendarRow,
    type CalendarPlanRow,
    type CalendarCell,
    type QueuedCellChange,
} from './rate-calendar-row';
import type { Inclusion } from './calendar-tools';
export type RateRoom = {
    id: number;
    name: string;
    maxAdults: number;
    plans: CalendarPlanRow[];
};
type Calendar = {
    dates: string[];
    from: string;
    to: string;
    roomTypes: RateRoom[];
    inventory?: Inventory;
    inclusions?: Record<number, Inclusion[]>;
};
export function RateCalendarGrid({
    calendar,
    rooms,
    room,
    today,
    weekendDays = [],
    expanded = false,
    currency,
    decimals,
    queued = {},
    todayHeader,
    onSelectCell,
}: {
    calendar: Calendar;
    rooms: RateRoom[];
    room: string;
    today: string;
    weekendDays?: number[];
    expanded?: boolean;
    currency: string;
    decimals: number;
    queued?: Record<string, QueuedCellChange>;
    todayHeader: RefObject<HTMLTableCellElement | null>;
    onSelectCell?: (
        roomTypeId: number,
        plan: CalendarPlanRow,
        cell: CalendarCell,
    ) => void;
}) {
    const [pinned, setPinned] = useState(true);
    const pinLabel = pinned ? 'Unpin column' : 'Pin column';
    const weekendSet = useMemo(() => {
        const set = new Set<string>();
        for (const date of calendar.dates) {
            if (weekendDays.includes(getISODay(parseISO(date)))) {
                set.add(date);
            }
        }
        return set;
    }, [calendar.dates, weekendDays]);

    return (
        <div
            className={cn(
                'flex min-w-0 flex-col overflow-hidden border bg-card',
                calendar.inventory
                    ? 'min-h-60 flex-1 border-x-0 print:flex-none'
                    : 'rounded-xl',
                calendar.inventory &&
                    !expanded &&
                    '-mx-3 sm:-mx-5 md:rounded-b-xl md:border-b-0 print:mx-0',
            )}
        >
            <div
                key={calendar.from + calendar.to}
                className={cn(
                    'overflow-auto',
                    calendar.inventory ? 'flex-1' : 'max-h-[65dvh]',
                )}
            >
                <table
                    aria-label={
                        calendar.inventory ? 'Rate calendar' : 'Saved prices'
                    }
                    className={cn(
                        'w-full border-separate border-spacing-0 text-xs [&_td]:border-b [&_th]:border-b',
                        calendar.inventory && 'h-full',
                        !pinned && '[&_tr>:first-child]:static!',
                    )}
                >
                    <thead className="sticky top-0 z-20 bg-card">
                        <tr>
                            <th className="sticky left-0 z-30 w-48 min-w-32 border-r bg-card px-3 text-left font-medium sm:min-w-48">
                                <div className="flex items-center justify-between gap-1">
                                    <div>
                                        {calendar.inventory
                                            ? 'Rate plan'
                                            : 'Room type'}
                                        <span className="block text-muted-foreground">
                                            Prices in {currency}
                                        </span>
                                    </div>
                                    <Hint label={pinLabel}>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className={cn(
                                                'size-7 shrink-0',
                                                pinned
                                                    ? 'bg-primary/10 text-primary'
                                                    : 'text-muted-foreground',
                                            )}
                                            aria-label={pinLabel}
                                            aria-pressed={pinned}
                                            onClick={() => setPinned(!pinned)}
                                        >
                                            {pinned ? (
                                                <Pin className="size-3.5 fill-current" />
                                            ) : (
                                                <PinOff className="size-3.5" />
                                            )}
                                        </Button>
                                    </Hint>
                                </div>
                            </th>
                            {calendar.dates.map((date) => (
                                <th
                                    key={date}
                                    scope="col"
                                    ref={date === today ? todayHeader : null}
                                    className={cn(
                                        'min-w-21 border-r py-2 font-medium last:border-r-0',
                                        weekendSet.has(date) && 'bg-muted/50',
                                        date === today && 'bg-primary/5',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'block text-[11px] text-muted-foreground',
                                            date === today &&
                                                'font-semibold text-primary',
                                        )}
                                    >
                                        {date === today
                                            ? 'Today'
                                            : format(parseISO(date), 'EEE')}
                                    </span>
                                    <time dateTime={date} className="text-sm">
                                        {format(parseISO(date), 'd MMM')}
                                    </time>
                                </th>
                            ))}
                        </tr>
                    </thead>

                    {rooms.map((rt) => {
                        const rows = rt.plans.map((plan) => (
                            <RateCalendarRow
                                key={plan.id}
                                dates={calendar.dates}
                                inclusions={calendar.inclusions?.[plan.id]}
                                roomTypeName={rt.name}
                                today={today}
                                roomTypeId={rt.id}
                                plan={plan}
                                weekendSet={weekendSet}
                                currency={currency}
                                decimals={decimals}
                                showRoom={!calendar.inventory}
                                queuedMap={queued}
                                onSelectCell={onSelectCell}
                            />
                        ));
                        return calendar.inventory ? (
                            <InventoryRow
                                key={rt.id}
                                dates={calendar.dates}
                                today={today}
                                nights={calendar.inventory[rt.id]}
                                room={rt.name}
                                planCount={rt.plans.length}
                            >
                                {rows}
                            </InventoryRow>
                        ) : (
                            <tbody key={rt.id}>{rows}</tbody>
                        );
                    })}
                    {calendar.inventory && (
                        <tbody aria-hidden="true" className="h-full">
                            <tr className="h-full">
                                <td className="sticky left-0 z-10 border-r bg-card p-0" />
                                {calendar.dates.map((date) => (
                                    <td
                                        key={date}
                                        className={cn(
                                            'border-r p-0 last:border-r-0',
                                            weekendSet.has(date) &&
                                                'bg-muted/35',
                                            date === today && 'bg-primary/5',
                                        )}
                                    />
                                ))}
                            </tr>
                        </tbody>
                    )}
                    {calendar.inventory && (
                        <InventoryRow
                            dates={calendar.dates}
                            today={today}
                            nights={calendar.inventory[room || 'all']}
                        />
                    )}
                </table>
            </div>
        </div>
    );
}
