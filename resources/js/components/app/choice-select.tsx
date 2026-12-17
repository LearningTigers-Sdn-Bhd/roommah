import { useId, type ReactNode } from 'react';
import {
    Select,
    SelectTrigger,
    SelectValue,
    SelectContent,
    SelectItem,
} from '@/components/ui/select';
type Option = {
    value: string;
    label: string;
    detail?: string;
    prefix?: ReactNode;
    disabled?: boolean;
};
export function ChoiceSelect({
    label,
    value,
    options,
    onChange,
    placeholder,
    className,
    name,
}: {
    /** Set it to send the choice with a plain form. */
    name?: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    placeholder?: string;
    className?: string;
}) {
    const id = useId();
    return (
        <div className="grid min-w-0 gap-1.5">
            <label className="text-sm font-medium" htmlFor={id}>
                {label}
            </label>
            <Select name={name} value={value} onValueChange={onChange}>
                <SelectTrigger
                    id={id}
                    className={`min-h-10 w-full min-w-0 rounded-xl px-3 text-left data-[size=default]:h-auto [&>[data-slot=select-value]]:min-w-0 [&>[data-slot=select-value]]:flex-1 ${className ?? ''}`}
                >
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent
                    avoidCollisions
                    collisionPadding={12}
                    className="w-(--radix-select-trigger-width) rounded-xl shadow-lg motion-reduce:animate-none"
                >
                    {options.map((option) => (
                        <SelectItem
                            key={option.value}
                            textValue={option.label}
                            value={option.value}
                            disabled={option.disabled}
                            className="cursor-pointer rounded-lg py-2 data-[state=checked]:bg-primary/10 [&>span:last-child]:min-w-0 [&>span:last-child]:flex-1"
                        >
                            <span className="flex w-full min-w-0 items-center gap-2.5">
                                {option.prefix}
                                <span className="min-w-0 flex-1 truncate font-medium">
                                    {option.label}
                                </span>
                                {option.detail && (
                                    <span className="max-w-[42%] truncate text-xs text-muted-foreground">
                                        {option.detail}
                                    </span>
                                )}
                            </span>
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
