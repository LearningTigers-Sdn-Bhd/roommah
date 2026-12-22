import { Check, ChevronsUpDown } from "lucide-react";
import { useState, type ComponentProps, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from "@/components/ui/command";
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from "@/components/ui/popover";

export function Combobox({
    options,
    value,
    onValueChange,
    label,
    placeholder,
    disabled,
    className,
    children,
    ...trigger
}: Pick<ComponentProps<typeof Button>, 'id' | 'aria-invalid' | 'aria-describedby'> & {
    options: {
        value: string;
        label: string;
        group?: string;
        /** Shown before the label. */
        icon?: ReactNode;
    }[];
    value?: string;
    onValueChange: (value: string) => void;
    label: string;
    placeholder: string;
    disabled?: boolean;
    className?: string;
    /** Replaces the trigger's text, for a richer card. */
    children?: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const selected = options.find((item) => item.value === value);
    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    {...trigger}
                    role="combobox"
                    aria-haspopup="dialog"
                    aria-expanded={open}
                    disabled={disabled}
                    className={cn('min-w-0 justify-between', className)}
                >
                    <span className="sr-only">{label}: </span>
                    {children ?? (
                        <span className="flex min-w-0 items-center gap-2">
                            {selected?.icon}
                            <span className="truncate">
                                {selected?.label ?? placeholder}
                            </span>
                        </span>
                    )}
                    <ChevronsUpDown className="text-muted-foreground" />
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                aria-label={label}
                className="w-[max(14rem,var(--radix-popover-trigger-width))] max-w-[calc(100vw-2rem)] p-0"
            >
                <Command label={label}>
                    <CommandInput autoFocus placeholder={placeholder} />
                    <CommandList>
                        <CommandEmpty>No matches found.</CommandEmpty>
                        {[
                            ...new Set(options.map((option) => option.group)),
                        ].map((group) => (
                            <CommandGroup key={group ?? ""} heading={group}>
                                {options
                                    .filter((option) => option.group === group)
                                    .map((option) => (
                                        <CommandItem
                                            key={option.value}
                                            value={option.value}
                                            keywords={[option.label]}
                                            onSelect={() => {
                                                setOpen(false);
                                                if (option.value !== value)
                                                    onValueChange(option.value);
                                            }}
                                        >
                                            {option.icon}
                                            {option.label}
                                            {option.value === value && (
                                                <Check className="ml-auto" />
                                            )}
                                        </CommandItem>
                                    ))}
                            </CommandGroup>
                        ))}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
