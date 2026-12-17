import { StatusBadge } from '@/components/app/status-badge';

export type DeliveryStatus =
    | 'pending'
    | 'retrying'
    | 'delivered'
    | 'refused'
    | 'failed';

const tone = {
    pending: 'warning',
    retrying: 'warning',
    delivered: 'success',
    refused: 'danger',
    failed: 'danger',
} as const;

export function DeliveryStatusBadge({ status }: { status: DeliveryStatus }) {
    return (
        <StatusBadge tone={tone[status]}>
            <span className="capitalize">{status}</span>
        </StatusBadge>
    );
}
