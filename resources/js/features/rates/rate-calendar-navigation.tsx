import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    addMonths,
    startOfMonth,
    endOfMonth,
    addDays,
    format,
    parseISO,
} from 'date-fns';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { Button } from '@/components/ui/button';
export function RateCalendarNavigation({
    calendar,
    today,
    onRange,
    onPrefetch,
    onToday,
}: {
    calendar: { from: string; to: string; dates: string[] };
    today: string;
    onToday?: () => void;
    onPrefetch?: (from: string, to: string) => void;
    onRange: (from: string, to: string) => void;
}) {
    const [draft, setDraft] = useState<{ from: string; to: null } | null>(null);
    function visit(from: string, to: string) {
        setDraft(null);
        onRange(from, to);
    }
    const from = parseISO(calendar.from);
    const days = calendar.dates.length;
    const monthly =
        from.getDate() === 1 &&
        format(endOfMonth(from), 'yyyy-MM-dd') === calendar.to;
    function show(start: Date, length: number | 'month', action = visit) {
        action(
            format(
                length === 'month' ? startOfMonth(start) : start,
                'yyyy-MM-dd',
            ),
            format(
                length === 'month'
                    ? endOfMonth(start)
                    : addDays(start, length - 1),
                'yyyy-MM-dd',
            ),
        );
    }
    function move(direction: number, action = visit) {
        if (monthly) show(addMonths(from, direction), 'month', action);
        else show(addDays(from, days * direction), days, action);
    }
    return (
        <>
            <div className="flex items-center max-sm:[&_svg.lucide-calendar-range]:hidden [&>button]:rounded-none max-sm:[&>button]:px-2 max-sm:[&>button]:text-xs [&>button+button]:-ml-px [&>button:first-child]:rounded-l-lg [&>button:last-child]:rounded-r-lg">
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Previous range"
                    onMouseEnter={() => onPrefetch && move(-1, onPrefetch)}
                    onFocus={() => onPrefetch && move(-1, onPrefetch)}
                    onClick={() => move(-1)}
                >
                    <ChevronLeft />
                </Button>
                <DateRangePicker
                    label="Calendar range"
                    businessDate={today}
                    value={draft ?? calendar}
                    onValueChange={(range) => {
                        if (!range)
                            visit(
                                today,
                                format(
                                    addDays(parseISO(today), 13),
                                    'yyyy-MM-dd',
                                ),
                            );
                        else if (range.to) visit(range.from, range.to);
                        else setDraft({ from: range.from, to: null });
                    }}
                />
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Next range"
                    onMouseEnter={() => onPrefetch && move(1, onPrefetch)}
                    onFocus={() => onPrefetch && move(1, onPrefetch)}
                    onClick={() => move(1)}
                >
                    <ChevronRight />
                </Button>
            </div>
            <Button
                variant="outline"
                onClick={() => {
                    setDraft(null);
                    if (onToday && calendar.dates.includes(today)) onToday();
                    else show(parseISO(today), monthly ? 'month' : days);
                }}
            >
                Today
            </Button>
            <ToggleGroup
                type="single"
                variant="outline"
                aria-label="Range length"
                value={monthly ? 'month' : String(days)}
                onValueChange={(value) => {
                    if (value)
                        show(from, value === 'month' ? 'month' : Number(value));
                }}
            >
                {['14', '21', 'month'].map((value) => (
                    <ToggleGroupItem
                        key={value}
                        className="h-9 px-3 whitespace-nowrap"
                        value={value}
                    >
                        {value === 'month' ? 'Month' : value + ' days'}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
        </>
    );
}
