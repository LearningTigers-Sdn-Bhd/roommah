import { Fragment } from 'react';
import { format, parseISO, isWeekend } from 'date-fns';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuTrigger,
    DropdownMenuContent,
    DropdownMenuItem,
} from '@/components/ui/dropdown-menu';
import { CalendarPlus, ChevronDown, ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';
import { TimelineRow } from './timeline-row';
import type { Props, TimelineView } from './use-timeline-view';
import type { useBoard } from './board';
import type { Move } from './move-stay';
import type { StayViewStay } from './front-desk-types';

function Occupancy({ data }: { data: Props }) {
    const o = data.occupancy;
    const mode = data.timelineSettings.occupancy_rows;
    const series: [string, typeof o.total][] = [];
    if (mode !== 'split') series.push(['All units', o.total]);
    if (mode !== 'total') {
        if (o.private_rooms[0]?.inventory)
            series.push(['Private rooms', o.private_rooms]);
        if (o.shared_dorms[0]?.inventory)
            series.push(['Dorm beds', o.shared_dorms]);
    }
    return series.map(([name, days]) => (
        <tr key={name} className="bg-card text-xs">
            <th
                scope="row"
                className="sticky left-0 border-t border-r bg-card px-3 text-left"
            >
                {name}
                <div className="font-normal text-muted-foreground">
                    Free / occupancy
                </div>
            </th>
            {days.map((m) => (
                <td
                    key={m.date}
                    className={cn(
                        'border-t border-r py-2 text-center tabular-nums',
                        m.date === data.window.today && 'bg-primary/5',
                    )}
                    title={m.sold + ' sold · ' + m.blocked + ' blocked'}
                >
                    <div className="mx-auto mb-1 h-1 w-11 overflow-hidden rounded-full bg-foreground/10">
                        <div
                            className={cn(
                                'h-full rounded-full',
                                m.free === 0
                                    ? 'bg-destructive'
                                    : (m.occupancy_percent ?? 0) >= 80
                                      ? 'bg-amber-500'
                                      : 'bg-teal-500',
                            )}
                            style={{ width: (m.occupancy_percent ?? 0) + '%' }}
                        />
                    </div>
                    <div
                        className={cn(
                            'font-semibold',
                            m.free === 0 && 'text-destructive',
                        )}
                    >
                        {m.free} free
                    </div>
                    <div className="text-[11px] text-muted-foreground">
                        {m.occupancy_percent == null
                            ? '—'
                            : m.occupancy_percent + '%'}
                    </div>
                </td>
            ))}
        </tr>
    ));
}

const maxDays = 30;
function ExtendDays({
    length,
    extend,
}: {
    length: number;
    extend: (days: number) => void;
}) {
    const remaining = maxDays - length;
    if (remaining <= 0) return null;
    const choices = [7, 14, 21].filter((days) => days <= remaining);
    if (!choices.includes(remaining)) choices.push(remaining);
    return (
        <div className="sticky top-0 hidden h-[54px] items-center border-b bg-card px-2 @min-[148px]/spare:flex">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm">
                        <CalendarPlus />
                        Extend days
                        <ChevronDown />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    {choices.map((days) => (
                        <DropdownMenuItem
                            key={days}
                            onSelect={() => extend(days)}
                        >
                            +{days} {days === 1 ? 'day' : 'days'}{' '}
                            <span className="ml-auto pl-4 text-xs text-muted-foreground">
                                {length + days} total
                            </span>
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}
type GridProps = {
    extend: (days: number) => void;
    children?: React.ReactNode;
    expanded: boolean;
    data: Props;
    board: ReturnType<typeof useBoard>;
    view: TimelineView;
    groups: [string, ReturnType<typeof useBoard>['rows']][];
    names: string[];
    canPlan: boolean;
    cell: string;
    open: (stay: StayViewStay) => void;
    move: (move: Move) => void;
};
export function TimelineGrid({
    extend,
    children,
    expanded,
    data,
    board,
    view,
    groups,
    names,
    canPlan,
    cell,
    open,
    move,
}: GridProps) {
    const { dates, business_date: today } = data.window;
    const settings = data.timelineSettings;
    const { folds, setFolds } = view;
    const unassigned = Map.groupBy(board.unassigned, (s) => s.room_type_id);
    const shared = {
        compact: view.compact,
        currency: data.currency,
        rooms: data.rooms,
        canView: data.permissions.can_view_reservations,
        showStatus: view.status,
        dates,
        calendarToday: data.window.today,
        today,
        cell,
        open,
        drop:
            canPlan && data.permissions.can_manage_reservations
                ? (id: number, room: Move['room'], arrival: string) => {
                      const stay = data.stays.find(
                          (s) =>
                              s.unit_id === id &&
                              s.can_drag &&
                              s.status === 'confirmed',
                      );
                      if (stay && stay.room_type_id === room.room_type_id)
                          move({ stay, room, arrival });
                  }
                : undefined,
    };
    const plans = view.rates
        ? data.rates.filter((r) => view.visible.includes(r.rate_plan_id))
        : [];
    function prices(type?: number) {
        return plans
            .filter((plan) =>
                type == null
                    ? board.rows.some(
                          (r) => r.room.room_type_id === plan.room_type_id,
                      )
                    : plan.room_type_id === type,
            )
            .map((plan) => (
                <tr
                    className="bg-amber-100 text-xs font-medium text-amber-950 dark:bg-amber-950 dark:text-amber-100"
                    key={plan.room_type_id + '-' + plan.rate_plan_id}
                >
                    <th
                        scope="row"
                        className="sticky left-0 border-t border-r bg-amber-100 px-3 py-2 text-left dark:bg-amber-950"
                    >
                        {type == null && (
                            <div className="truncate">
                                {plan.room_type_name}
                            </div>
                        )}
                        <div
                            className="truncate font-semibold"
                            title={plan.rate_plan_name}
                        >
                            {plan.rate_plan_name} · {data.currency}
                        </div>
                    </th>
                    {plan.days.map((d) => (
                        <td
                            key={d.date}
                            className="border-t border-r text-center tabular-nums"
                        >
                            {d.stop_sell ? 'Closed' : (d.amount ?? '—')}
                        </td>
                    ))}
                </tr>
            ));
    }

    const closed = names.every((name) => folds.includes(name));
    function heading(key: string, name: string, count: number) {
        const folded = folds.includes(key);
        const Icon = folded ? ChevronRight : ChevronDown;
        return (
            <tr className="bg-foreground/[.045]">
                <th
                    colSpan={dates.length + 1}
                    className="border-t p-0 text-left"
                >
                    <button
                        className="sticky left-0 flex min-h-8 max-w-[85vw] items-center gap-2 px-3 text-xs font-semibold hover:text-primary"
                        aria-expanded={!folded}
                        onClick={() =>
                            setFolds(
                                folded
                                    ? folds.filter((k) => k !== key)
                                    : [...folds, key],
                            )
                        }
                    >
                        <Icon className="size-3.5" />
                        <span className="truncate">{name}</span>
                        <span className="rounded-full bg-card px-2 py-0.5 text-[11px] text-muted-foreground">
                            {count}
                        </span>
                    </button>
                </th>
            </tr>
        );
    }
    return (
        <div
            key={dates[0]}
            role="region"
            tabIndex={0}
            aria-label="Room timeline"
            className={cn(
                'grid min-w-0 grid-cols-[max-content_minmax(0,1fr)] overflow-auto border-y bg-card [--border:color-mix(in_oklab,var(--foreground)_10%,var(--card))]',
                'min-h-60 flex-1 print:flex-none',
                !expanded &&
                    '-mx-3 sm:-mx-5 md:rounded-b-xl md:border-b-0 print:mx-0',
            )}
        >
            <table
                className="table-fixed border-separate border-spacing-0 text-sm [--label:124px] sm:[--label:204px]"
                style={{
                    width: 'calc(var(--label) + ' + dates.length * 84 + 'px)',
                }}
            >
                <caption className="sr-only">
                    Room and bed stays by date. Stays run from the middle of
                    arrival day to the middle of departure day.
                </caption>
                <thead className="sticky top-0 z-20 bg-card shadow-xs">
                    <tr>
                        <th
                            scope="col"
                            className="sticky left-0 z-10 w-(--label) border-r bg-card px-3 text-left"
                        >
                            <div className="text-xs">
                                Rooms · {board.rows.length}
                            </div>
                            <button
                                className="text-xs font-normal text-muted-foreground hover:text-primary"
                                onClick={() => setFolds(closed ? [] : names)}
                            >
                                {closed ? 'Expand all' : 'Collapse all'}
                            </button>
                        </th>
                        {dates.map((d) => {
                            const day = parseISO(d);
                            return (
                                <th
                                    scope="col"
                                    key={d}
                                    className={cn(
                                        'border-r py-2 text-xs font-medium',
                                        isWeekend(day) && 'bg-foreground/[.04]',
                                        d === data.window.today &&
                                            'bg-primary text-primary-foreground',
                                    )}
                                >
                                    <div className="text-[11px]">
                                        {d === data.window.today
                                            ? 'Today'
                                            : d === today
                                              ? 'Business'
                                              : format(day, 'EEE')}
                                    </div>
                                    <div
                                        className={cn(
                                            'mx-auto mt-0.5 w-fit rounded-md px-2 py-0.5 font-semibold tabular-nums',
                                            d === data.window.today &&
                                                'bg-primary text-primary-foreground',
                                        )}
                                    >
                                        {format(day, 'd MMM')}
                                    </div>
                                </th>
                            );
                        })}
                    </tr>
                    {settings.occupancy_position === 'top' && (
                        <Occupancy data={data} />
                    )}
                </thead>
                <tbody>
                    {unassigned.size > 0 &&
                        heading(
                            '_unassigned',
                            'Unassigned stays',
                            board.unassigned.length,
                        )}
                    {!folds.includes('_unassigned') &&
                        Array.from(unassigned, ([id, stays]) => (
                            <TimelineRow
                                key={id}
                                {...shared}
                                stays={stays}
                                unassigned={
                                    data.rooms.find(
                                        (r) => r.room_type_id === id,
                                    )?.room_type_name ?? 'No room assigned'
                                }
                            />
                        ))}
                    {board.group !== 'room_type' && prices()}
                    {groups.map(([name, rows]) => (
                        <Fragment key={name}>
                            {heading(name, name, rows.length)}
                            {!folds.includes(name) && (
                                <>
                                    {board.group === 'room_type' &&
                                        prices(rows[0].room.room_type_id)}
                                    {rows.map((r) => (
                                        <TimelineRow
                                            key={r.room.row_key}
                                            {...r}
                                            {...shared}
                                            select={board.select}
                                            canPlan={canPlan}
                                            dayUses={data.dayUses.filter(
                                                (v) =>
                                                    v.room_id ===
                                                    r.room.room_id,
                                            )}
                                        />
                                    ))}
                                </>
                            )}
                        </Fragment>
                    ))}
                    {children}
                    <tr aria-hidden="true" className="h-full">
                        <td className="sticky left-0 border-r bg-card p-0" />
                        {dates.map((date) => (
                            <td
                                key={date}
                                className={cn(
                                    'border-r p-0',
                                    isWeekend(parseISO(date)) &&
                                        'bg-foreground/[.025]',
                                    date === data.window.today &&
                                        'bg-primary/[.07]',
                                )}
                            />
                        ))}
                    </tr>
                </tbody>
                {settings.occupancy_position === 'bottom' && (
                    <tfoot className="sticky bottom-0 z-10 bg-card">
                        <Occupancy data={data} />
                    </tfoot>
                )}
            </table>
            <div className="@container/spare min-w-0 bg-[repeating-linear-gradient(135deg,transparent_0_6px,var(--border)_6px_7px)]">
                <ExtendDays length={dates.length} extend={extend} />
            </div>
        </div>
    );
}
