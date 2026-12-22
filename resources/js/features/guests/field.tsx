import type { ReactNode } from 'react';
import InputError from '@/components/app/input-error';

/** A visible label, the control, a hint and the error beside it. */
export function Field({
    label,
    hint,
    error,
    children,
    className,
}: {
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <label
            className={
                'grid min-w-0 content-start gap-1.5 text-sm font-medium ' +
                (className ?? '')
            }
        >
            {label}
            {children}
            {hint && (
                <span className="text-xs font-normal text-muted-foreground">
                    {hint}
                </span>
            )}
            <InputError message={error} />
        </label>
    );
}
