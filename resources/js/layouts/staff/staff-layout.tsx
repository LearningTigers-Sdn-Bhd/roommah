import AppLayoutTemplate from '@/layouts/staff/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types/navigation';

export default function StaffLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            {children}
        </AppLayoutTemplate>
    );
}
