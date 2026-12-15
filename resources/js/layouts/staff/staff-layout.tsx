import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { AppShell } from '@/components/app/app-shell';
import { DateText } from '@/components/app/date-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { usePermissions } from '@/hooks/use-permissions';
import { staffNav } from '@/layouts/staff/nav';
import { index as inbox } from '@/routes/account/inbox';
import { dashboard } from '@/routes/property';
import { end as endSupportAccess } from '@/routes/support/access';
import type { AppLayoutProps } from '@/types/ui';

export default function StaffLayout(layout: AppLayoutProps) {
    const {
        currentProperty,
        propertyFeatures,
        supportAccess,
        accessibleProperties,
        unreadNotificationsCount,
        businessDate,
    } = usePage().props;
    const { can } = usePermissions();
    const items = staffNav(
        currentProperty?.status === 'suspended'
            ? undefined
            : currentProperty?.code,
        Boolean(supportAccess),
    ).filter(
        (item) =>
            (!item.permission || can(item.permission)) &&
            (!item.liveOnly || currentProperty?.status === 'live') &&
            (!item.feature || propertyFeatures?.[item.feature]),
    );
    const header = (
        <div className="ml-auto flex min-w-0 items-center gap-2 sm:gap-4">
            {businessDate && (
                <p className="hidden text-sm whitespace-nowrap text-muted-foreground sm:block">
                    Business date{' '}
                    <span className="font-medium text-foreground">
                        <DateText value={businessDate} />
                    </span>
                </p>
            )}
            {!supportAccess && accessibleProperties.length > 0 && (
                <Combobox
                    label="Property"
                    placeholder="Choose property"
                    value={currentProperty?.code}
                    options={accessibleProperties.map((property) => ({
                        value: property.code,
                        label: property.name + ' · ' + property.code,
                    }))}
                    onValueChange={(code) => router.visit(dashboard(code))}
                />
            )}
            {!supportAccess && unreadNotificationsCount !== null && (
                <Button
                    asChild
                    variant="ghost"
                    size="icon"
                    className="relative shrink-0"
                >
                    <Link
                        href={inbox()}
                        aria-label={
                            'Inbox, ' + unreadNotificationsCount + ' unread'
                        }
                    >
                        <Bell />
                        {unreadNotificationsCount > 0 && (
                            <Badge className="absolute -top-1 -right-1 rounded-full px-1.5 py-0 tabular-nums">
                                {unreadNotificationsCount}
                            </Badge>
                        )}
                    </Link>
                </Button>
            )}
        </div>
    );
    return (
        <AppShell {...layout} portal="Staff" items={items} header={header}>
            {supportAccess && (
                <div
                    role="status"
                    className="flex flex-wrap items-center justify-between gap-3 border-b border-amber-300 bg-amber-50 px-5 py-2.5 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                >
                    <span>
                        <strong>Support view active</strong> (read-only)
                        {supportAccess.reason
                            ? ` · Reason: ${supportAccess.reason.replaceAll('_', ' ')}`
                            : ''}
                        {supportAccess.expiresAt ? (
                            <>
                                {' '}
                                · Expires{' '}
                                <DateText value={supportAccess.expiresAt} />
                            </>
                        ) : null}
                    </span>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(endSupportAccess.url())}
                    >
                        End support access
                    </Button>
                </div>
            )}
            {layout.children}
        </AppShell>
    );
}
