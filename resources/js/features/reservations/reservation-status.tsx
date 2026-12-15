import { StatusBadge } from '@/components/app/status-badge';

const map: Record<
    string,
    { label: string; tone: 'neutral' | 'success' | 'warning' | 'danger' }
> = {
    confirmed: { label: 'Confirmed', tone: 'neutral' },
    in_house: { label: 'In house', tone: 'success' },
    checked_in: { label: 'Checked in', tone: 'success' },
    completed: { label: 'Completed', tone: 'neutral' },
    checked_out: { label: 'Checked out', tone: 'neutral' },
    cancelled: { label: 'Cancelled', tone: 'danger' },
    no_show: { label: 'No-show', tone: 'warning' },
};

export function ReservationStatus({ status }: { status: string }) {
    const item = map[status] ?? {
        label: status.replaceAll('_', ' '),
        tone: 'neutral' as const,
    };

    return <StatusBadge tone={item.tone}>{item.label}</StatusBadge>;
}
