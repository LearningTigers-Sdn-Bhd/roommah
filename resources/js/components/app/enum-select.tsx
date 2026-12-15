import type { ComponentProps } from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type EnumOption<T extends string = string> = { value: T; label: string };
export function EnumSelect<T extends string>({
    options,
    value,
    onValueChange,
    placeholder,
    name,
    disabled,
    ...trigger
}: {
    options: EnumOption<T>[];
    value: T;
    onValueChange: (value: T) => void;
    placeholder?: string;
    name?: string;
} & Omit<ComponentProps<typeof SelectTrigger>, 'value' | 'onChange'>) {
    return (
        <Select
            name={name}
            disabled={disabled}
            value={value}
            onValueChange={(next) => {
                const option = options.find((item) => item.value === next);
                if (option) onValueChange(option.value);
            }}
        >
            <SelectTrigger className="w-full" {...trigger}>
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {options.map((item) => (
                    <SelectItem key={item.value} value={item.value}>
                        {item.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
