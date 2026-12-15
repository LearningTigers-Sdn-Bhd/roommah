import { StatusBadge } from '@/components/app/status-badge';
import { statuses, type Submission } from '@/features/finance/e-invoices/types';
export function SubmissionStatus({ status }: { status: Submission['status'] }) {
    return (
        <StatusBadge
            tone={
                status === 'valid'
                    ? 'success'
                    : status === 'invalid'
                      ? 'danger'
                      : status === 'cancelled'
                        ? 'neutral'
                        : 'warning'
            }
        >
            {statuses[status]}
        </StatusBadge>
    );
}
