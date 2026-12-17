import { StatusBadge } from '@/components/app/status-badge';

const tones = {
    sent: 'blue',
    delivered: 'success',
    bounced: 'orange',
    complained: 'purple',
    failed: 'danger',
    suppressed: 'slate',
} as const;

export function MailStatus({
    event,
}: {
    event: App.Data.Notifications.AdminMailEventData;
}) {
    return (
        <StatusBadge tone={tones[event.status]}>
            {event.statusLabel}
        </StatusBadge>
    );
}
