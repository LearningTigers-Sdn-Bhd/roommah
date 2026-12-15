import { Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { index } from '@/routes/admin/mail-log';
import { show } from '@/routes/admin/properties';
export default function MailDetails({
    event,
}: {
    event: App.Data.Notifications.AdminMailEventData;
}) {
    return (
        <main className="mx-auto grid w-full max-w-4xl min-w-0 gap-5 p-4 wrap-anywhere sm:p-8">
            <Head title="Delivery details" />
            <Link className="text-sm underline" href={index()}>
                Mail log
            </Link>
            <PageHeader
                title={event.subject || 'No subject'}
                actions={<StatusBadge>{event.statusLabel}</StatusBadge>}
            />
            <dl className="grid gap-4 rounded-xl border p-5 text-sm sm:grid-cols-[10rem_1fr]">
                {Object.entries({
                    'Sent (UTC)': (
                        <DateText value={event.sentAt} timeZone="UTC" />
                    ),
                    Recipient: event.recipient,
                    Recipients: event.recipientCount,
                    Property: event.propertyCode ? (
                        <Link
                            className="underline"
                            href={show(event.propertyCode)}
                        >
                            {event.propertyName} · {event.propertyCode}
                        </Link>
                    ) : (
                        'Platform'
                    ),
                    Sender: event.actorName ?? event.actorTypeLabel,
                    'Sender type': event.actorTypeLabel,
                    Notification: event.notificationType,
                    'Provider message ID': event.providerMessageId,
                    'Delivery error': event.error,
                }).map(([key, val]) => (
                    <div key={key} className="contents">
                        <dt className="text-muted-foreground">{key}</dt>
                        <dd>{val ?? '—'}</dd>
                    </div>
                ))}
            </dl>
        </main>
    );
}
