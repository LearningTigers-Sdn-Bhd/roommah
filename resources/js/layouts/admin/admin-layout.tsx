import { TwoFactorReminder } from '@/features/admin/two-factor-reminder';
import { AppShell } from '@/components/app/app-shell';
import { usePage } from '@inertiajs/react';
import { adminNav } from '@/layouts/admin/nav';
import { dashboard, search } from '@/routes/admin';
import type { AppLayoutProps } from '@/types/ui';

const searchRecords = (q: string) => search({ query: { q } });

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
                    { title: 'Admin', href: dashboard() },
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
                    ? adminNav.filter(
                          (i) => i.group !== 'Finance' && !i.external,
                      )
                    : adminNav
            }
            recordSearch={
                !locked &&
                props.homePortal?.kind === 'admin' &&
                props.auth.user?.email_verified_at
                    ? searchRecords
                    : undefined
            }
        >
            {props.auth.user && (locked || props.adminTwoFactorReminder) && (
                <TwoFactorReminder
                    key={props.auth.user.id}
                    userId={props.auth.user.id}
                    locked={locked}
                />
            )}
            {layout.children}
        </AppShell>
    );
}
