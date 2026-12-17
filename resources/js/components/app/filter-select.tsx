import type { LucideIcon } from 'lucide-react';
import { Children, isValidElement, type ReactNode } from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/** Radix refuses an empty item value, and "" is what "All" filters use. */
const NONE = '__none';

/** A filter dropdown. Pass `<option>` children, as for a native select. */
export function FilterSelect({
    label,
    icon: Icon,
    value,
    onChange,
    children,
}: {
    label: string;
    icon: LucideIcon;
    value: string;
    onChange: (value: string) => void;
    children: ReactNode;
}) {
    const options = Children.toArray(children).flatMap((child) =>
        isValidElement<{ value: string | number; children: ReactNode }>(child)
            ? [child.props]
            : [],
    );

    return (
        <Select
            value={value || NONE}
            onValueChange={(next) => onChange(next === NONE ? '' : next)}
        >
            <SelectTrigger
                aria-label={label}
                className="w-full min-w-0 cursor-pointer justify-start gap-2 rounded-lg bg-background *:data-[slot=select-value]:flex-1 *:data-[slot=select-value]:truncate"
            >
                <Icon className="hidden size-4 @md:block" />
                <SelectValue />
            </SelectTrigger>
            <SelectContent className="rounded-xl">
                {options.map((option) => (
                    <SelectItem
                        key={option.value}
                        value={String(option.value) || NONE}
                        className="cursor-pointer rounded-lg"
                    >
                        {option.children}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
