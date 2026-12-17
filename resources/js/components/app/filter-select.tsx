import type { LucideIcon } from 'lucide-react';
import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';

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
    return (
        <div className="relative min-w-0">
            <Icon className="pointer-events-none absolute top-1/2 left-3 hidden size-4 -translate-y-1/2 text-muted-foreground @md:block" />
            <select
                aria-label={label}
                className="h-9 w-full cursor-pointer appearance-none truncate rounded-lg border border-input bg-background pr-8 pl-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none @md:pl-9"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                {children}
            </select>
            <ChevronDown className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
        </div>
    );
}
