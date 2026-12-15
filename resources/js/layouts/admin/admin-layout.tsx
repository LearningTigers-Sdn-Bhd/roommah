import { AppShell } from '@/components/app/app-shell';
import { adminNav } from '@/layouts/admin/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function AdminLayout(layout: AppLayoutProps) {
    return <AppShell {...layout} portal="Platform admin" items={adminNav} />;
}
