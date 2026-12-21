import { differenceInCalendarDays, format, parseISO } from 'date-fns';
import { Progress } from '@/components/ui/progress';

function relative(days: number) {
    return days === 1 ? 'tomorrow' : 'in ' + days + ' days';
}

/** A small tear-off calendar page: month and day, with the year when it is not this one. */
function DateTile({
    label,
    date,
    today,
}: {
    label: string;
    date: string;
    today: string;
}) {
    const value = parseISO(date);
    const sameYear = date.slice(0, 4) === today.slice(0, 4);
    return (
        <time
            dateTime={date}
            aria-label={label + ' ' + format(value, 'EEEE d MMMM yyyy')}
            title={label + ': ' + format(value, 'EEE d MMM yyyy')}
            className="w-11 shrink-0 overflow-hidden rounded-lg border bg-card text-center leading-none"
        >
            <span className="block bg-muted py-1 text-[10px] font-semibold uppercase">
                {format(value, sameYear ? 'MMM' : 'MMM yy')}
            </span>
            <span className="block py-1 text-base font-semibold tabular-nums">
                {format(value, 'd')}
            </span>
        </time>
    );
}

/** When the block next matters, and its night count, then progress between the first and last night. */
export function BlockDuration({
    block,
    today,
}: {
    block: App.Data.Rooms.RoomBlockData;
    today: string;
}) {
    const start = parseISO(today);
    const upcoming = block.state === 'upcoming';
    const days = upcoming
        ? differenceInCalendarDays(parseISO(block.starts_on), start)
        : differenceInCalendarDays(parseISO(block.ends_on), start) + 1;
    // Tonight counts: the first night of a running block is night 1.
    const night = upcoming
        ? 0
        : Math.min(
              differenceInCalendarDays(start, parseISO(block.starts_on)) + 1,
              block.nights,
          );
    const length = block.nights + (block.nights === 1 ? ' night' : ' nights');
    const progress = upcoming
        ? length + ' · not started'
        : 'Night ' + night + ' of ' + block.nights;
    return (
        <div className="flex min-w-0 flex-wrap items-center gap-x-6 gap-y-2">
            <div className="w-44 shrink-0">
                <p
                    className={
                        'text-base font-semibold ' +
                        (upcoming ? '' : 'text-amber-700 dark:text-amber-400')
                    }
                >
                    {upcoming ? 'Starts ' : 'Back on sale '}
                    {relative(days)}
                </p>
                <p className="text-xs text-muted-foreground">{progress}</p>
            </div>
            <div className="flex max-w-lg min-w-60 flex-1 items-center gap-3">
                <DateTile
                    label="First night"
                    date={block.starts_on}
                    today={today}
                />
                <Progress
                    value={(night / block.nights) * 100}
                    aria-label={progress}
                    className="h-2 flex-1 [&>*]:bg-amber-500"
                />
                <DateTile
                    label="Last night"
                    date={block.ends_on}
                    today={today}
                />
            </div>
        </div>
    );
}
