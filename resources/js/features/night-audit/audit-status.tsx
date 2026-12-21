import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const tones = {
    success:
        'border-emerald-200 dark:border-emerald-900 bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    warning:
        'border-amber-200 dark:border-amber-900 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-300',
    danger: 'border-red-200 dark:border-red-900 bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-300',
    neutral: 'bg-muted text-foreground',
};

/** The one thing to know first: can the audit run, is it running, did it finish. */
export function AuditStatus({
    tone,
    icon: Icon,
    title,
    children,
}: {
    tone: keyof typeof tones;
    icon: LucideIcon;
    title: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className={cn('flex gap-3 rounded-xl border p-4', tones[tone])}>
            <Icon aria-hidden className="mt-0.5 size-5 shrink-0" />
            <div className="grid gap-1">
                <p className="font-semibold">{title}</p>
                {children && <div className="text-xs">{children}</div>}
            </div>
        </div>
    );
}
