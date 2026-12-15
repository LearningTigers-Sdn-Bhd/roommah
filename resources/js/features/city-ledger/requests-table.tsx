import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { DateText } from '@/components/app/date-text';
import { Records } from '@/components/app/records';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { usePermissions } from '@/hooks/use-permissions';
import { resolve } from '@/routes/finance/city-ledger/cancellation-requests';
import { show } from '@/routes/reservations';
export type Cancellation = {
    reservation_id: number;
    reference: string;
    company: string;
    status: string;
    requested_at: string;
};
export function RequestsTable({ rows }: { rows: Cancellation[] }) {
    const { editable, propertyCode: property } = useSetupAccess(
        'reservations.manage',
    );
    const { can } = usePermissions();
    return (
        <Records
            title="Unanswered requests"
            rows={rows}
            identify={(r) => r.reservation_id}
            columns={{
                Booking: (r) =>
                    can('reservations.view') ? (
                        <Link
                            className="underline"
                            href={show([property, r.reservation_id])}
                        >
                            {r.reference}
                        </Link>
                    ) : (
                        r.reference
                    ),
                Company: (r) => r.company,
                Status: (r) => r.status.replaceAll('_', ' '),
                Requested: (r) => <DateText value={r.requested_at} />,
                Action: (r) =>
                    editable ? (
                        <ActionDialog
                            title="Mark answered"
                            description={
                                'Remove ' +
                                r.reference +
                                ' from the pending list without cancelling the booking?'
                            }
                            route={resolve([property, r.reservation_id])}
                        />
                    ) : (
                        'Awaiting response'
                    ),
            }}
        />
    );
}
