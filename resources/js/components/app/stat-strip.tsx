import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** Headline numbers in one joined card. Cells wrap and stretch, so any count fills the row. */
export function StatStrip({
    label,
    children,
}: {
    label?: string;
    children: ReactNode;
}) {
    return (
        <dl
            aria-label={label}
            className="flex flex-wrap gap-px overflow-hidden rounded-xl border bg-border"
        >
            {children}
        </dl>
    );
}

export function Stat({
    label,
    note,
    icon: Icon,
    children,
}: {
    label: ReactNode;
    note?: ReactNode;
    icon: LucideIcon;
    children: ReactNode;
}) {
    return (
        <div className="flex min-w-40 flex-1 flex-col justify-between gap-3 bg-card p-4 @5xl:gap-4 @5xl:p-5">
            <dt className="flex items-start justify-between gap-3">
                <span>
                    <span className="block text-sm font-medium">{label}</span>
                    {note && (
                        <span className="mt-0.5 block text-xs text-muted-foreground">
                            {note}
                        </span>
                    )}
                </span>
                <span className="shrink-0 rounded-full bg-primary/10 p-2 text-primary @5xl:p-2.5">
                    <Icon className="size-4" />
                </span>
            </dt>
            <dd className="text-2xl font-semibold tracking-tight wrap-anywhere tabular-nums @5xl:text-3xl">
                {children}
            </dd>
        </div>
    );
}
