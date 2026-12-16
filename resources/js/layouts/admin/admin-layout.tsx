import { ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { AppShell } from '@/components/app/app-shell';
import { Link, usePage } from '@inertiajs/react';
import { adminNav } from '@/layouts/admin/nav';
import { dashboard, search } from '@/routes/admin';
import { edit } from '@/routes/security';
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
    const remind = Boolean(props.adminTwoFactorReminder);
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
            {remind && (
                // Same width and gutters as the page below, so the edges line up.
                <div className="mx-auto w-full max-w-7xl px-4 pt-4 sm:px-8 sm:pt-6">
                    <div
                        className="flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100"
                        role="status"
                    >
                        <span className="rounded-lg bg-amber-100 p-2 dark:bg-amber-900/60">
                            <ShieldCheck className="size-5" aria-hidden />
                        </span>
                        <div className="min-w-48 flex-1 text-sm">
                            <p className="font-medium">Protect your account</p>
                            <p className="text-amber-800 dark:text-amber-200/80">
                                {locked
                                    ? 'Your access is read-only until you turn on two-factor authentication.'
                                    : 'Two-factor authentication keeps your account safe if your password is stolen.'}
                            </p>
                        </div>
                        <Button asChild size="sm">
                            <Link href={edit()}>Enable two-factor</Link>
                        </Button>
                    </div>
                </div>
            )}
            {layout.children}
        </AppShell>
    );
}
