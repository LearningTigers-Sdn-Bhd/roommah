import { Link } from '@inertiajs/react';
import { Settings2, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { SystemPage } from '@/features/admin/system-page';
import { cn } from '@/lib/utils';
import { index as admins } from '@/routes/admin/admins';
import { edit } from '@/routes/admin/settings';

const sections = {
    general: { label: 'General', icon: Settings2, href: edit() },
    admins: { label: 'Administrators', icon: Users, href: admins() },
};

export function SettingsLayout({
    section,
    description,
    action,
    children,
}: {
    section: keyof typeof sections;
    description: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    const current = sections[section];
    return (
        <SystemPage
            title="Platform settings"
            description="Manage administrator access, property launches and media storage."
        >
            <div className="grid min-w-0 items-start gap-4 @3xl:grid-cols-[13.5rem_minmax(0,1fr)] @5xl:gap-6">
                <nav
                    aria-label="Platform settings"
                    className="flex flex-wrap gap-1 rounded-xl border bg-card p-1.5 @3xl:flex-col"
                >
                    <h2 className="w-full px-3 pt-2 pb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                        Settings
                    </h2>
                    {Object.entries(sections).map(
                        ([key, { href, label, icon: Icon }]) => (
                            <Link
                                key={key}
                                href={href}
                                aria-current={
                                    section === key ? 'page' : undefined
                                }
                                className={cn(
                                    'flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors hover:bg-muted',
                                    section === key
                                        ? 'bg-primary/10 text-primary hover:bg-primary/10'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Icon aria-hidden className="size-4" />
                                {label}
                            </Link>
                        ),
                    )}
                </nav>
                <section className="@container grid min-w-0 gap-4 rounded-xl border bg-card p-4 @5xl:p-6">
                    <header className="flex flex-wrap items-center justify-between gap-3">
                        <div className="min-w-0 flex-1 basis-64">
                            <h2 className="text-lg font-semibold tracking-tight">
                                {current.label}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                        {action}
                    </header>
                    {children}
                </section>
            </div>
        </SystemPage>
    );
}
