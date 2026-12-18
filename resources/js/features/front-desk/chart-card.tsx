import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
export function ChartCard({
    title,
    icon: Icon,
    control,
    children,
}: {
    title: string;
    icon: LucideIcon;
    control?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="@container min-w-0 overflow-hidden rounded-2xl border bg-card">
            <header className="flex min-h-14 flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5 sm:px-6">
                <h3 className="flex items-center gap-2 text-base font-semibold tracking-tight">
                    <Icon
                        aria-hidden
                        className="size-4 shrink-0 text-muted-foreground"
                    />
                    {title}
                </h3>
                {control}
            </header>
            {children}
        </section>
    );
}
