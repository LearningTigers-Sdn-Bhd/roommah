import { format, parseISO } from 'date-fns';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverTrigger,
    PopoverContent,
} from '@/components/ui/popover';

export function DatePicker({
    value,
    onValueChange,
    businessDate,
    label,
    disabled,
}: {
    value: string | null;
    onValueChange: (value: string | null) => void;
    businessDate: string;
    label: string;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const selected = value ? parseISO(value) : undefined;
    const today = parseISO(businessDate);
    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button type="button" variant="outline" disabled={disabled}>
                    <CalendarDays />
                    {value ? (
                        <>
                            <span className="sr-only">{label}: </span>
                            <DateText value={value} />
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
                    mode="single"
                    today={today}
                    defaultMonth={selected ?? today}
                    selected={selected}
                    onSelect={(date) => {
                        onValueChange(date ? format(date, 'yyyy-MM-dd') : null);
                        setOpen(false);
                    }}
                />
            </PopoverContent>
        </Popover>
    );
}
