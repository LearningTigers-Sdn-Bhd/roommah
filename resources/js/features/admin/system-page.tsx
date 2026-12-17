import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { dashboard } from '@/routes/admin';
import type { BreadcrumbItem } from '@/types/navigation';

export function SystemPage({
    title,
    description,
    leading,
    action,
    parent,
    children,
}: {
    title: string;
    description?: ReactNode;
    leading?: ReactNode;
    action?: ReactNode;
    parent?: BreadcrumbItem;
    children: ReactNode;
}) {
    const { url } = usePage();
    setLayoutProps({
        breadcrumbs: [
            { title: 'Admin', href: dashboard() },
            ...(parent ? [parent] : []),
            { title, href: url },
        ],
    });

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title={title} />
            <header className="flex flex-wrap items-center justify-between gap-3">
                {leading}
                <div
                    className={
                        leading ? 'min-w-0 flex-1' : 'min-w-0 flex-1 basis-64'
                    }
                >
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        {title}
                    </h1>
                    {description && (
                        <p className="text-[13px] text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </header>
            {children}
        </div>
    );
}
