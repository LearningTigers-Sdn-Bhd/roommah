import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { AppShell } from '@/components/app/app-shell';
import { SupportBanner } from '@/components/app/support-banner';
import { WorkspaceSwitcher } from '@/components/app/workspace-switcher';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/hooks/use-permissions';
import { NightAuditHost } from '@/layouts/staff/night-audit-host';
import { HeaderBusinessDate } from '@/layouts/staff/header-business-date';
import { staffNav } from '@/layouts/staff/nav';
import { useBusinessDateRefresh } from '@/layouts/staff/use-business-date-refresh';
import { useStaffBreadcrumbs } from '@/layouts/staff/use-staff-breadcrumbs';
import { StaffSidebar } from '@/layouts/staff/staff-sidebar';
import { index as inbox } from '@/routes/account/inbox';
import type { AppLayoutProps } from '@/types/ui';

export default function StaffLayout(layout: AppLayoutProps) {
    const {
        currentProperty,
        propertyFeatures,
        reportMenu,
        supportAccess,
        unreadNotificationsCount,
        businessDate,
        waitingChatsCount,
    } = usePage().props;
    const { can } = usePermissions();
    useBusinessDateRefresh();
    // Without an open property (none, or suspended) the plain sidebar and header switcher stay.
    const code =
        currentProperty?.status === 'suspended'
            ? undefined
            : currentProperty?.code;
    const items = staffNav(code, reportMenu)
        .filter(
            (item) =>
                (!item.permission || can(item.permission)) &&
                (!item.liveOnly || currentProperty?.status === 'live') &&
                (!item.feature || propertyFeatures?.[item.feature]),
        )
        .map((item) =>
            item.feature === 'aiAssistant'
                ? { ...item, badge: waitingChatsCount }
                : item,
        );
    const breadcrumbs = useStaffBreadcrumbs(items, code, layout.breadcrumbs);
    const bell = !supportAccess && unreadNotificationsCount !== null && (
        <Button
            asChild
            variant="ghost"
            size="icon"
            className="relative shrink-0"
        >
            <Link
                href={inbox()}
                aria-label={'Inbox, ' + unreadNotificationsCount + ' unread'}
            >
                <Bell />
                {unreadNotificationsCount > 0 && (
                    <Badge className="absolute -top-1 -right-1 rounded-full px-1.5 py-0 tabular-nums">
                        {unreadNotificationsCount}
                    </Badge>
                )}
            </Link>
        </Button>
    );
    const header = (
        <div className="ml-auto flex min-w-0 items-center gap-2 sm:gap-4">
            {businessDate && (
                <HeaderBusinessDate
                    date={businessDate}
                    inSidebar={Boolean(code)}
                />
            )}
            {!code && !supportAccess && <WorkspaceSwitcher />}
            {!code && bell}
        </div>
    );
    return (
        <AppShell
            {...layout}
            portal="Staff"
            breadcrumbs={breadcrumbs}
            items={items}
            header={header}
            end={bell && <div className="border-l pl-2 sm:pl-4">{bell}</div>}
            sidebar={
                code && (
                    <StaffSidebar
                        code={code}
                        items={items}
                        footer={!supportAccess && <WorkspaceSwitcher card />}
                    />
                )
            }
        >
            {supportAccess && (
                <SupportBanner
                    reason={supportAccess.reason}
                    startedAt={supportAccess.startedAt}
                />
            )}
            {layout.children}
            {code &&
                currentProperty?.status === 'live' &&
                can('night-audit.run') && <NightAuditHost code={code} />}
        </AppShell>
    );
}
