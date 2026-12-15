import { Head, Link, router } from '@inertiajs/react';
import { Bell, CheckCheck, ExternalLink, Mail, MailOpen } from 'lucide-react';
import {
    index as inboxRoute,
    markAllRead,
    markRead,
    markUnread,
} from '@/actions/App/Http/Controllers/Notifications/NotificationInboxController';
import { edit as notificationPrefsRoute } from '@/actions/App/Http/Controllers/Notifications/UserNotificationPreferenceController';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type NotificationItem = {
    id: string;
    type: string;
    typeLabel: string;
    icon: string;
    tone: string;
    title: string;
    body: string;
    url: string | null;
    propertyCode: string | null;
    propertyName: string | null;
    read: boolean;
    readAt: string | null;
    createdAt: string;
};

type Props = {
    notifications: {
        data: NotificationItem[];
        current_page: number;
        last_page: number;
        total: number;
    };
    tab: 'all' | 'unread';
    unreadCount: number;
};

export default function AccountInbox({
    notifications,
    tab,
    unreadCount,
}: Props) {
    return (
        <div className="mx-auto grid w-full max-w-4xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Inbox" />
            <PageHeader
                title="Inbox"
                description="Notifications from properties you have access to."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link href={notificationPrefsRoute.url()}>
                                <Bell className="size-4" />
                                Preferences
                            </Link>
                        </Button>
                        {unreadCount > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                onClick={() =>
                                    router.post(
                                        markAllRead.url(),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <CheckCheck className="size-4" />
                                Mark all read
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="flex flex-wrap gap-1.5">
                <Link
                    href={inboxRoute.url({ query: { tab: 'all' } })}
                    aria-current={tab === 'all' ? 'page' : undefined}
                    className={cn(
                        'rounded-md border px-3 py-1.5 text-sm font-medium transition-colors',
                        tab === 'all'
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                    )}
                >
                    All
                </Link>
                <Link
                    href={inboxRoute.url({ query: { tab: 'unread' } })}
                    aria-current={tab === 'unread' ? 'page' : undefined}
                    className={cn(
                        'rounded-md border px-3 py-1.5 text-sm font-medium transition-colors',
                        tab === 'unread'
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                    )}
                >
                    Unread ({unreadCount})
                </Link>
            </div>

            {notifications.data.length === 0 ? (
                <EmptyState
                    title={
                        tab === 'unread'
                            ? 'No unread notifications'
                            : 'Your inbox is empty'
                    }
                    description="New alerts and property updates will appear here."
                />
            ) : (
                <div className="divide-y rounded-lg border bg-card">
                    {notifications.data.map((item) => {
                        const safeInternalUrl =
                            item.url && item.url.startsWith('/')
                                ? item.url
                                : null;

                        return (
                            <article
                                key={item.id}
                                className={cn(
                                    'flex flex-wrap items-start justify-between gap-4 p-4 text-sm',
                                    !item.read && 'bg-muted/30',
                                )}
                            >
                                <div className="min-w-0 flex-1 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        {!item.read && (
                                            <StatusBadge tone="success">
                                                New
                                            </StatusBadge>
                                        )}
                                        <span className="font-medium text-foreground">
                                            {item.title}
                                        </span>
                                        {item.propertyName && (
                                            <span className="text-xs text-muted-foreground">
                                                · {item.propertyName}
                                            </span>
                                        )}
                                    </div>
                                    {item.body && (
                                        <p className="whitespace-pre-wrap text-muted-foreground">
                                            {item.body}
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        {item.typeLabel} ·{' '}
                                        <DateText value={item.createdAt} />
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-1.5">
                                    {safeInternalUrl && (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link href={safeInternalUrl}>
                                                <ExternalLink className="size-3.5" />
                                                Open
                                            </Link>
                                        </Button>
                                    )}
                                    {item.read ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.delete(
                                                    markUnread.url(item.id),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Mail className="size-3.5" />
                                            Mark unread
                                        </Button>
                                    ) : (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.post(
                                                    markRead.url(item.id),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <MailOpen className="size-3.5" />
                                            Mark read
                                        </Button>
                                    )}
                                </div>
                            </article>
                        );
                    })}
                </div>
            )}

            {notifications.last_page > 1 && (
                <div className="flex items-center justify-between text-sm">
                    <span className="text-muted-foreground">
                        Page {notifications.current_page} of{' '}
                        {notifications.last_page}
                    </span>
                    <div className="flex gap-2">
                        {notifications.current_page > 1 && (
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={inboxRoute.url({
                                        query: {
                                            tab,
                                            page:
                                                notifications.current_page - 1,
                                        },
                                    })}
                                >
                                    Previous
                                </Link>
                            </Button>
                        )}
                        {notifications.current_page <
                            notifications.last_page && (
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={inboxRoute.url({
                                        query: {
                                            tab,
                                            page:
                                                notifications.current_page + 1,
                                        },
                                    })}
                                >
                                    Next
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
