import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { dashboard } from '@/routes/property';
import type { BreadcrumbItem } from '@/types/navigation';
export function OfficePage({
    title,
    description,
    actions,
    children,
    parent,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    parent?: BreadcrumbItem;
}) {
    const {
        url,
        props: { currentProperty },
    } = usePage();
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard(currentProperty!.code) },
            ...(parent ? [parent] : []),
            { title, href: url },
        ],
    });
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 grid-cols-1 gap-6 px-4 py-6 wrap-anywhere sm:p-8 print:p-0">
            <Head title={title} />
            <PageHeader
                title={title}
                description={description}
                actions={actions}
            />
            {children}
        </div>
    );
}
