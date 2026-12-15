import { Link } from '@inertiajs/react';
import { memo } from 'react';
import { show as reservationShow } from '@/actions/App/Http/Controllers/Reservations/ReservationPageController';
import type {
    StayViewBlock,
    StayViewRoom,
    StayViewStay,
} from '@/features/front-desk/front-desk-types';
import { cn } from '@/lib/utils';

const statusTone: Record<string, string> = {
    confirmed: 'bg-sky-600/90 text-white hover:bg-sky-600',
    checked_in: 'bg-emerald-600/90 text-white hover:bg-emerald-600',
    checked_out: 'bg-muted-foreground/70 text-white hover:bg-muted-foreground',
};

export const TimelineRow = memo(function TimelineRow({
    property,
    room,
    dates,
    stays,
    blocks,
    canViewReservations,
}: {
    property: string;
    room: StayViewRoom;
    dates: string[];
    stays: StayViewStay[];
    blocks: StayViewBlock[];
    canViewReservations: boolean;
}) {
    const label = room.bed_label
        ? `${room.number} · ${room.bed_label}`
        : room.number;

    const stayByDate = new Map<
        string,
        { stay: StayViewStay; isStart: boolean; span: number }
    >();
    const covered = new Set<string>();

    for (const stay of stays) {
        for (const seg of stay.segments) {
            if (seg.row_key !== room.row_key) continue;
            const startIdx = Math.max(
                0,
                dates.findIndex((d) => d >= seg.first_night),
            );
            let endIdx = -1;
            for (let i = dates.length - 1; i >= 0; i--) {
                if (dates[i] <= seg.last_night) {
                    endIdx = i;
                    break;
                }
            }
            if (startIdx >= 0 && endIdx >= startIdx) {
                const span = endIdx - startIdx + 1;
                stayByDate.set(dates[startIdx], { stay, isStart: true, span });
                for (let i = startIdx + 1; i <= endIdx; i++) {
                    covered.add(dates[i]);
                }
            }
        }
    }

    const blockedDates = new Set<string>();
    for (const block of blocks) {
        const matchesRoom =
            block.row_key === room.row_key ||
            (block.room_id === room.room_id &&
                (block.bed_id ?? null) === room.bed_id);
        if (!matchesRoom) continue;
        for (const date of dates) {
            if (date >= block.start_date && date <= block.end_date) {
                blockedDates.add(date);
            }
        }
    }

    return (
        <tr className="h-10">
            <th
                scope="row"
                className="sticky left-0 z-10 border-r bg-card px-3 py-1.5 text-left font-normal whitespace-nowrap"
            >
                <div className="flex items-center justify-between gap-2">
                    <span className="font-medium text-foreground">{label}</span>
                    <span className="text-[11px] text-muted-foreground capitalize">
                        {room.housekeeping_status.replaceAll('_', ' ')}
                    </span>
                </div>
            </th>
            {dates.map((date) => {
                if (covered.has(date)) return null;
                const entry = stayByDate.get(date);
                if (entry) {
                    const { stay, span } = entry;
                    const barLabel = `${stay.guest_name ?? stay.reference}, ${stay.arrival_date} to ${stay.departure_date}, ${stay.status.replaceAll('_', ' ')}`;
                    const barClass = cn(
                        'block truncate rounded px-2 py-1 text-xs font-medium focus-visible:ring-2 focus-visible:outline-none',
                        statusTone[stay.status] ??
                            'bg-primary text-primary-foreground',
                    );
                    return (
                        <td
                            key={date}
                            colSpan={span}
                            className="border-r p-0.5 align-middle last:border-r-0"
                        >
                            {canViewReservations ? (
                                <Link
                                    href={reservationShow({
                                        property,
                                        reservation: stay.reservation_id,
                                    })}
                                    aria-label={barLabel}
                                    className={barClass}
                                >
                                    {stay.guest_name ?? stay.reference}
                                </Link>
                            ) : (
                                <span
                                    tabIndex={0}
                                    aria-label={barLabel}
                                    className={barClass}
                                >
                                    {stay.guest_name ?? stay.reference}
                                </span>
                            )}
                        </td>
                    );
                }

                const isBlocked = blockedDates.has(date);
                return (
                    <td
                        key={date}
                        className={cn(
                            'border-r p-0.5 last:border-r-0',
                            isBlocked && 'bg-amber-500/20',
                        )}
                        title={isBlocked ? 'Blocked' : undefined}
                    />
                );
            })}
        </tr>
    );
});
