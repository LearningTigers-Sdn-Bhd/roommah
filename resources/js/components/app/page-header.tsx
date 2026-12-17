import type { ReactNode } from 'react';
export function PageHeader({
    title,
    description,
    actions,
    level = 1,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    level?: 1 | 2;
}) {
    const Heading = level === 2 ? 'h2' : 'h1';
    return (
        <header className="flex flex-wrap items-center justify-between gap-4">
            <div className="space-y-1">
                <Heading
                    className={
                        level === 2
                            ? 'text-lg font-semibold tracking-tight'
                            : 'text-2xl font-semibold tracking-tight'
                    }
                >
                    {title}
                </Heading>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions}
        </header>
    );
}
