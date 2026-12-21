import { differenceInCalendarDays, parseISO } from 'date-fns';
import {
    CircleCheck,
    SprayCan,
    ShieldCheck,
    SquareUserRound,
} from 'lucide-react';
import { StayHover } from './stay-summary';
import { StayEdges } from './stay-edges';
import { Fragment, useState } from 'react';
import { Plus, Ban, ChevronLeft, ChevronRight } from 'lucide-react';
import { roomName, dateLabel } from './board';
import { projectStays } from './timeline-bars';
import { cn } from '@/lib/utils';
import type {
    StayViewRoom as Room,
    StayViewStay as Stay,
    StayViewBlock,
} from './front-desk-types';

export type DayUse = {
    room_id: number;
    date: string;
    reservation_id: number;
    guest_name: string | null;
    reference: string;
    starts_at: string;
    ends_at: string;
};
type Props = {
    compact: boolean;
    currency: string;
    rooms: Room[];
    canView: boolean;
    showStatus: boolean;
    room?: Room;
    unassigned?: string;
    dates: string[];
    stays: Stay[];
    blocks?: StayViewBlock[];
    dayUses?: DayUse[];
    calendarToday: string;
    today: string;
    open: (stay: Stay) => void;
    select?: (room: Room, date: string, end?: string) => void;
    canPlan?: boolean;
    drop?: (id: number, room: Room, date: string) => void;
    cell: string;
};
const countries = new Intl.DisplayNames(['en'], {
    type: 'region',
    fallback: 'none',
});

function GuestFlag({ code }: { code: string | null }) {
    const region = code?.trim().toUpperCase();
    if (!region || !/^[A-Z]{2}$/.test(region) || region === 'ZZ') return null;
    const country = countries.of(region);
    if (!country) return null;
    return (
        <span
            role="img"
            aria-label={country}
            title={country}
            className="shrink-0 text-sm leading-none"
        >
            {String.fromCodePoint(
                ...Array.from(
                    region,
                    (letter) => 0x1f1e6 + letter.charCodeAt(0) - 65,
                ),
            )}
        </span>
    );
}

const dragType = 'application/x-roommah-stay';

export function TimelineRow({
    compact,
    currency,
    rooms,
    canView,
    showStatus,
    room,
    unassigned,
    dates,
    stays,
    blocks = [],
    dayUses = [],
    calendarToday,
    today,
    open,
    select,
    canPlan,
    drop,
    cell,
}: Props) {
    const HouseIcon =
        room?.housekeeping_status === 'dirty'
            ? SprayCan
            : room?.housekeeping_status === 'inspected'
              ? ShieldCheck
              : CircleCheck;
    const label = room ? roomName(room) : 'Unassigned';
    const bars = projectStays(
        stays,
        room?.row_key ?? 'unassigned-' + stays[0].room_type_id,
        dates,
    );
    const [pick, setPick] = useState<{ start: number; end: number } | null>(
        null,
    );
    const free = dates.map(
        (date, i) =>
            date >= today &&
            !blocks.some((b) => b.starts_on <= date && b.ends_on >= date) &&
            !bars.some((b) => b.left <= 2 * i + 1 && b.right > 2 * i + 1),
    );
    const lanes = Math.max(1, ...bars.map((b) => b.lane + 1));
    return (
        <tr className="group">
            <th
                scope="row"
                className="sticky left-0 z-10 border-t border-r bg-card px-3 py-0.5 text-left group-hover:bg-muted"
            >
                <div className="flex items-center gap-2">
                    <div className="min-w-0 flex-1">
                        <div
                            className={cn(
                                'truncate text-sm font-semibold',
                                !room && 'text-amber-700 dark:text-amber-300',
                            )}
                        >
                            {label}
                            {showStatus && room?.do_not_disturb && ' · DND'}
                        </div>
                        <div
                            className={cn(
                                'truncate text-[11px] font-normal text-muted-foreground',
                                compact && room && 'sr-only',
                            )}
                            title={room?.room_type_name ?? unassigned}
                        >
                            {room?.room_type_name ?? unassigned}
                        </div>
                    </div>
                    {showStatus && room && (
                        <span
                            title={room.housekeeping_status}
                            className={cn(
                                'flex items-center gap-1 rounded-full px-1.5 py-1 text-[10px] font-medium capitalize',
                                room.housekeeping_status === 'dirty'
                                    ? 'bg-amber-500/10 text-amber-800 dark:text-amber-300'
                                    : 'bg-accent text-accent-foreground',
                            )}
                        >
                            <HouseIcon className="size-3.5" />
                            <span className="max-sm:sr-only">
                                {room.housekeeping_status}
                            </span>
                        </span>
                    )}
                </div>
            </th>
            <td colSpan={dates.length} className="border-t p-0">
                <div
                    className="isolate grid group-hover:bg-muted/30"
                    style={{
                        gridTemplateColumns:
                            'repeat(' + dates.length * 2 + ', minmax(0, 1fr))',
                        gridTemplateRows:
                            'repeat(' +
                            lanes +
                            (compact ? ', 32px)' : ', 42px)'),
                    }}
                >
                    {dates.map((date, i) => {
                        const available = room && canPlan && free[i];
                        const start = pick ? Math.min(pick.start, i) : i;
                        const end = pick ? Math.max(pick.start, i) : i;
                        const valid =
                            pick && free.slice(start, end + 1).every(Boolean);
                        const selected =
                            pick &&
                            i >= Math.min(pick.start, pick.end) &&
                            i <= Math.max(pick.start, pick.end);
                        return (
                            <div
                                key={date}
                                style={{
                                    gridColumn: i * 2 + 1 + ' / span 2',
                                    gridRow: '1 / -1',
                                }}
                                className={cn(
                                    'border-r last:border-r-0',
                                    [0, 6].includes(
                                        new Date(date).getUTCDay(),
                                    ) && 'bg-primary/[.035]',
                                    date === calendarToday &&
                                        'bg-primary/[.07]',
                                    selected && 'bg-primary/20',
                                )}
                            >
                                {available && select && (
                                    <button
                                        type="button"
                                        aria-label={
                                            'Plan ' +
                                            label +
                                            ' on ' +
                                            dateLabel(date)
                                        }
                                        onClick={() => select(room, date)}
                                        draggable
                                        onDragStart={(e) => {
                                            e.dataTransfer.setData(
                                                'application/x-roommah-nights',
                                                date,
                                            );
                                            setPick({ start: i, end: i });
                                        }}
                                        onDragEnd={() => setPick(null)}
                                        onDragOver={(e) => {
                                            if (valid && pick) {
                                                e.preventDefault();
                                                if (pick.end !== i)
                                                    setPick({
                                                        ...pick,
                                                        end: i,
                                                    });
                                                return;
                                            }
                                            if (
                                                drop &&
                                                e.dataTransfer.types.includes(
                                                    dragType,
                                                )
                                            ) {
                                                e.preventDefault();
                                                e.currentTarget.dataset.over =
                                                    'true';
                                            }
                                        }}
                                        onDragLeave={(e) =>
                                            delete e.currentTarget.dataset.over
                                        }
                                        onDrop={(e) => {
                                            delete e.currentTarget.dataset.over;
                                            if (valid) {
                                                e.preventDefault();
                                                setPick(null);
                                                select(
                                                    room,
                                                    dates[start],
                                                    dates[end],
                                                );
                                                return;
                                            }
                                            if (
                                                drop &&
                                                e.dataTransfer.types.includes(
                                                    dragType,
                                                )
                                            ) {
                                                e.preventDefault();
                                                drop(
                                                    Number(
                                                        e.dataTransfer.getData(
                                                            dragType,
                                                        ),
                                                    ),
                                                    room,
                                                    date,
                                                );
                                            }
                                        }}
                                        className={cn(
                                            'flex size-full items-center justify-center text-transparent hover:bg-primary/10 hover:text-primary focus-visible:text-primary data-[over]:bg-primary/15 data-[over]:text-primary',
                                            bars.some(
                                                (bar) =>
                                                    bar.right === 2 * i + 1,
                                            ) && 'pl-[50%]',
                                        )}
                                    >
                                        <Plus className="pointer-events-none size-4" />
                                    </button>
                                )}
                            </div>
                        );
                    })}
                    {blocks.map((block) => {
                        const first = dates.findIndex(
                            (d) => d >= block.starts_on,
                        );
                        const last = dates.findLastIndex(
                            (d) => d <= block.ends_on,
                        );
                        if (first < 0 || last < first) return null;
                        const reason =
                            block.reason_label ??
                            block.reason?.replaceAll('_', ' ') ??
                            'Blocked';
                        return (
                            <div
                                key={block.id}
                                title={'Blocked · ' + reason}
                                style={{
                                    gridColumn:
                                        first * 2 +
                                        (bars.some(
                                            (b) => b.right === first * 2 + 1,
                                        )
                                            ? 2
                                            : 1) +
                                        ' / ' +
                                        (last * 2 + 3),
                                    gridRow: 1,
                                    backgroundImage:
                                        'repeating-linear-gradient(135deg, transparent 0 5px, var(--border) 5px 6px)',
                                }}
                                className="mx-1 my-1.5 flex items-center gap-1 rounded-md border bg-muted px-2 text-xs font-medium text-muted-foreground"
                            >
                                <Ban className="size-3.5 shrink-0" />
                                <span className="truncate capitalize">
                                    {reason}
                                </span>
                            </div>
                        );
                    })}
                    {bars.map((bar) => {
                        const {
                            stay: s,
                            left,
                            right,
                            before,
                            after,
                            lane,
                        } = bar;
                        const narrow = right - left <= 2;
                        const count = s.adults + s.children;
                        const guests =
                            count === 1 ? '1 guest' : count + ' guests';
                        const nights = differenceInCalendarDays(
                            parseISO(s.departure_date),
                            parseISO(s.arrival_date),
                        );
                        const showGuest = cell === 'name' && !!s.guest_name;
                        const text =
                            cell === 'reference'
                                ? s.reference
                                : cell === 'guests'
                                  ? guests
                                  : (s.guest_name ?? s.reference);
                        const detail = [
                            text,
                            text !== s.reference && s.reference,
                            s.status.replaceAll('_', ' '),
                            dateLabel(s.arrival_date) +
                                ' – ' +
                                dateLabel(s.departure_date),
                            cell !== 'guests' && guests,
                            nights === 1 ? '1 night' : nights + ' nights',
                            s.balance_due && 'Balance due',
                        ]
                            .filter(Boolean)
                            .join(' · ');
                        const draggable =
                            !!drop && s.can_drag && s.status === 'confirmed';
                        return (
                            <Fragment key={s.unit_id + '-' + left}>
                                <StayHover
                                    stay={s}
                                    rooms={rooms}
                                    canView={canView}
                                >
                                    <button
                                        type="button"
                                        draggable={draggable}
                                        onDragStart={(e) =>
                                            e.dataTransfer.setData(
                                                dragType,
                                                String(s.unit_id),
                                            )
                                        }
                                        onClick={() => open(s)}
                                        aria-label={detail}
                                        style={{
                                            gridColumn:
                                                left + 1 + ' / ' + (right + 1),
                                            gridRow: lane + 1,
                                        }}
                                        className={cn(
                                            'mx-0.5 flex min-w-0 items-center gap-1 self-center overflow-hidden rounded-[4px] border px-1.5 text-left text-xs font-medium transition-colors hover:brightness-95 focus-visible:outline-2 focus-visible:outline-ring',
                                            compact ? 'h-7' : 'h-9',
                                            draggable &&
                                                'cursor-grab active:cursor-grabbing',
                                            s.status === 'checked_in'
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : s.status === 'confirmed'
                                                  ? 'border-primary/60 bg-[color-mix(in_oklab,var(--primary)_20%,var(--card))] text-foreground'
                                                  : 'border-muted-foreground/50 bg-muted text-muted-foreground',
                                            drop && s.can_drag && 'md:px-2.5',
                                            narrow &&
                                                'gap-0.5 px-1 text-[11px] md:px-2 [&>[role=img]]:text-xs [&>svg]:size-3.5',
                                            right - left === 1 &&
                                                'gap-0 px-0.5 md:px-1',
                                            before && 'pl-1',
                                            after && 'pr-1',
                                        )}
                                    >
                                        {before && (
                                            <ChevronLeft className="size-3 shrink-0" />
                                        )}
                                        {showGuest && right - left >= 2 && (
                                            <SquareUserRound
                                                aria-hidden
                                                className="size-4 shrink-0"
                                            />
                                        )}
                                        <span className="flex-1 truncate">
                                            {showGuest &&
                                            narrow &&
                                            s.nationality_code
                                                ? text.trim().split(/\s+/)[0]
                                                : text}
                                        </span>
                                        {s.balance_due && (
                                            <span className="ml-auto size-2 shrink-0 rounded-full bg-amber-500" />
                                        )}
                                        {showGuest && right - left >= 2 && (
                                            <GuestFlag
                                                code={s.nationality_code}
                                            />
                                        )}
                                        {after && (
                                            <ChevronRight className="size-3 shrink-0" />
                                        )}
                                    </button>
                                </StayHover>
                                {drop &&
                                    s.can_drag &&
                                    (s.status === 'confirmed' ||
                                        s.status === 'checked_in') && (
                                        <StayEdges
                                            bar={bar}
                                            dates={dates}
                                            currency={currency}
                                            compact={compact}
                                            today={today}
                                        />
                                    )}
                            </Fragment>
                        );
                    })}
                    {dates.map((date, i) => {
                        const visits = dayUses.filter((v) => v.date === date);
                        return visits.length ? (
                            <div
                                key={'day-' + date}
                                className="space-y-1 border-r px-1 pb-1"
                                style={{
                                    gridColumn: i * 2 + 1 + ' / span 2',
                                    gridRow: lanes + 1,
                                }}
                            >
                                {visits.map((v) => {
                                    const label =
                                        v.starts_at.slice(0, 5) +
                                        '–' +
                                        v.ends_at.slice(0, 5) +
                                        ' · ' +
                                        (v.guest_name ?? v.reference);
                                    return (
                                        <p
                                            key={label}
                                            title={label}
                                            className="truncate rounded border border-dashed border-primary/60 bg-accent px-1 py-1 text-xs text-accent-foreground"
                                        >
                                            {label}
                                        </p>
                                    );
                                })}
                            </div>
                        ) : null;
                    })}
                </div>
            </td>
        </tr>
    );
}
