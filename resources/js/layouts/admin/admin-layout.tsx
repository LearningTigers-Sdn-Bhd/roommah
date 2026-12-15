import { AppShell } from '@/components/app/app-shell';
import { Link, usePage } from '@inertiajs/react';
import { AdminSearch } from '@/features/admin/admin-search';
import { adminNav } from '@/layouts/admin/nav';
import { dashboard } from '@/routes/admin';
import { edit } from '@/routes/security';
import type { AppLayoutProps } from '@/types/ui';
export default function AdminLayout(layout: AppLayoutProps) {
    const { component, url, props } = usePage();
    const page = component
        .split('/')
        .filter((p) => p !== 'index')
        .at(-1)!
        .replaceAll('-', ' ');
    const locked = Boolean(props.adminRequiresTwoFactor);
    return (
        <AppShell
            breadcrumbs={
                layout.breadcrumbs ?? [
                    { title: 'Platform', href: dashboard() },
                    {
                        title:
                            props.currentProperty?.name ??
                            page.charAt(0).toUpperCase() + page.slice(1),
                        href: url,
                    },
                ]
            }
            portal="Platform admin"
            items={
                locked
                    ? adminNav.filter((i) => i.group !== 'Finance')
                    : adminNav
            }
            header={
                !locked && props.auth.user?.email_verified_at ? (
                    <AdminSearch key={url} />
                ) : null
            }
        >
            {locked && (
                <p
                    className="border-b bg-amber-50 px-5 py-3 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100"
                    role="status"
                >
                    Read-only access.{' '}
                    <Link href={edit()} className="underline">
                        Enable two-factor authentication
                    </Link>{' '}
                    for changes, search and commissions.
                </p>
            )}
            {layout.children}
        </AppShell>
    );
}
