import { format, parseISO } from 'date-fns';
import { CalendarRange } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverTrigger,
    PopoverContent,
} from '@/components/ui/popover';

type Range = { from: string; to: string | null };
export function DateRangePicker({
    value,
    onValueChange,
    businessDate,
    label,
    disabled,
}: {
    value: Range | null;
    onValueChange: (range: Range | null) => void;
    businessDate: string;
    label: string;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const today = parseISO(businessDate);
    const selected = value
        ? {
              from: parseISO(value.from),
              to: value.to ? parseISO(value.to) : undefined,
          }
        : undefined;
    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button type="button" variant="outline" disabled={disabled}>
                    <CalendarRange />
                    {value ? (
                        <>
                            <span className="sr-only">{label}: </span>
                            <DateText value={value.from} /> –{' '}
                            {value.to ? (
                                <DateText value={value.to} />
                            ) : (
                                'End date'
                            )}
                        </>
                    ) : (
                        label
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent
                aria-label={label}
                className="w-auto p-0"
                align="start"
            >
                <Calendar
                    autoFocus
                    mode="range"
                    resetOnSelect
                    today={today}
                    defaultMonth={selected?.from ?? today}
                    selected={selected}
                    onSelect={(range) => {
                        onValueChange(
                            range?.from
                                ? {
                                      from: format(range.from, 'yyyy-MM-dd'),
                                      to: range.to
                                          ? format(range.to, 'yyyy-MM-dd')
                                          : null,
                                  }
                                : null,
                        );
                        if (range?.to) setOpen(false);
                    }}
                />
                <Button
                    type="button"
                    variant="ghost"
                    className="w-full"
                    onClick={() => {
                        onValueChange(null);
                        setOpen(false);
                    }}
                >
                    Clear dates
                </Button>
            </PopoverContent>
        </Popover>
    );
}
