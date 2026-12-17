import { Check, ChevronsUpDown } from "lucide-react";
import { useState } from "react";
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
}: {
    options: { value: string; label: string; group?: string }[];
    value?: string;
    onValueChange: (value: string) => void;
    label: string;
    placeholder: string;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const selected = options.find((item) => item.value === value);
    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    role="combobox"
                    aria-haspopup="dialog"
                    aria-expanded={open}
                    disabled={disabled}
                    className="min-w-0 justify-between"
                >
                    <span className="sr-only">{label}: </span>
                    <span className="truncate">
                        {selected?.label ?? placeholder}
                    </span>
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
