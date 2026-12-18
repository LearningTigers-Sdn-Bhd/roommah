import type { StayViewStay as Stay } from './front-desk-types';

export function projectStays(stays: Stay[], key: string, dates: string[]) {
    const bars = stays
        .flatMap((stay) =>
            stay.segments.flatMap((segment) => {
                if (segment.row_key !== key) return [];
                const start = dates.findIndex((d) => d >= segment.first_night);
                const end = dates.findLastIndex((d) => d <= segment.last_night);
                if (start < 0 || end < start) return [];
                // Two tracks per date let a departure and the next arrival share a column.
                const before = start === 0 && stay.arrival_date < dates[0];
                const after =
                    end === dates.length - 1 &&
                    stay.departure_date > dates[end];
                return [
                    {
                        stay,
                        before,
                        after,
                        left: before ? 0 : start * 2 + 1,
                        right: after ? dates.length * 2 : end * 2 + 3,
                    },
                ];
            }),
        )
        .sort((a, b) => a.left - b.left || b.right - a.right);
    const ends: number[] = [];
    return bars.map((bar) => {
        const free = ends.findIndex((end) => end <= bar.left);
        const lane = free < 0 ? ends.length : free;
        ends[lane] = bar.right;
        return { ...bar, lane };
    });
}
