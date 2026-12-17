import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Empty,
    EmptyTitle,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
} from '@/components/ui/empty';

/** An `icon` gives it the larger look: a panel on its own, borderless inside a table. */
export function EmptyState({
    title,
    description,
    icon: Icon,
    children,
}: {
    title: string;
    description?: string;
    icon?: LucideIcon;
    children?: ReactNode;
}) {
    return (
        <Empty
            className={
                Icon
                    ? 'gap-4 rounded-xl border bg-muted/30 py-14 whitespace-normal in-data-[slot=table-cell]:border-0 in-data-[slot=table-cell]:bg-transparent md:py-16'
                    : 'whitespace-normal'
            }
        >
            <EmptyHeader>
                {Icon && (
                    <EmptyMedia className="size-14 rounded-2xl bg-primary/10 text-primary ring-8 ring-primary/5">
                        <Icon className="size-6" />
                    </EmptyMedia>
                )}
                <EmptyTitle className="mt-1">{title}</EmptyTitle>
                {description && (
                    <EmptyDescription>{description}</EmptyDescription>
                )}
            </EmptyHeader>
            {children}
        </Empty>
    );
}
