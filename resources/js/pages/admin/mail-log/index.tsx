import { Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { MailFilters, type Filters } from '@/features/admin/mail-filters';
import { show } from '@/routes/admin/mail-log';
type Props = Filters & {
    counts: Record<string, number>;
    events: {
        data: App.Data.Notifications.AdminMailEventData[];
        next_page_url: string | null;
        prev_page_url: string | null;
        current_page: number;
        last_page: number;
        total: number;
    };
};
export default function MailLog({ counts, events, ...options }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title="Mail log" />
            <PageHeader
                title="Mail log"
                description="All-time delivery counts across the platform"
            />
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
                {options.statuses.map((s) => (
                    <div
                        className="rounded-lg border p-3 text-sm"
                        key={s.value}
                    >
                        {s.label}
                        <p className="text-xl font-semibold">
                            {counts[s.value]}
                        </p>
                    </div>
                ))}
            </div>
            <MailFilters {...options} />
            {!events.data.length ? (
                <EmptyState
                    title="No mail found"
                    description="Try another date range or clear the filters."
                />
            ) : (
                <div className="divide-y rounded-xl border">
                    {events.data.map((event) => (
                        <Link
                            className="flex flex-wrap items-center justify-between gap-2 p-4 text-sm hover:bg-muted"
                            key={event.id}
                            href={show(event.id)}
                        >
                            <div className="min-w-0 wrap-anywhere">
                                <strong>{event.subject || 'No subject'}</strong>
                                <p className="text-muted-foreground">
                                    {event.recipient} ·{' '}
                                    {event.propertyName ?? 'Platform'}
                                </p>
                            </div>
                            <DateText value={event.sentAt} timeZone="UTC" />
                            <StatusBadge
                                tone={
                                    event.status === 'delivered'
                                        ? 'success'
                                        : event.status === 'sent'
                                          ? 'neutral'
                                          : 'warning'
                                }
                            >
                                {event.statusLabel}
                            </StatusBadge>
                        </Link>
                    ))}
                </div>
            )}
            <nav
                aria-label="Mail history"
                className="flex flex-wrap justify-between gap-3 text-sm"
            >
                {events.prev_page_url && (
                    <Link className="underline" href={events.prev_page_url}>
                        Previous
                    </Link>
                )}
                <span>
                    Page {events.current_page} of {events.last_page} ·{' '}
                    {events.total} messages
                </span>
                {events.next_page_url && (
                    <Link className="underline" href={events.next_page_url}>
                        Next
                    </Link>
                )}
            </nav>
        </main>
    );
}
