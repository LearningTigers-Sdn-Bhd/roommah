import type { ReactNode } from 'react';

/** One labelled number in a summary strip. */
export function Figure({
    label,
    children,
}: {
    label: ReactNode;
    children: ReactNode;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-lg font-semibold tabular-nums">{children}</dd>
        </div>
    );
}
