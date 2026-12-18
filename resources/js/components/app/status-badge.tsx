import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
const tones = {
    blue: 'bg-blue-50 text-blue-800 dark:bg-blue-950 dark:text-blue-300',
    orange: 'bg-orange-50 text-orange-800 dark:bg-orange-950 dark:text-orange-300',
    purple: 'bg-purple-50 text-purple-800 dark:bg-purple-950 dark:text-purple-300',
    slate: 'bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-300',
    neutral: 'bg-muted text-muted-foreground',
    success:
        'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    warning: 'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-300',
    danger: 'bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-300',
};
export function StatusBadge({
    tone = 'neutral',
    icon: Icon,
    children,
}: {
    tone?: keyof typeof tones;
    /** Replaces the dot. */
    icon?: LucideIcon;
    children: ReactNode;
}) {
    return (
        <Badge variant="secondary" className={tones[tone]}>
            {Icon ? (
                <Icon aria-hidden />
            ) : (
                <span
                    aria-hidden
                    className="size-1.5 rounded-full bg-current"
                />
            )}
            {children}
        </Badge>
    );
}
