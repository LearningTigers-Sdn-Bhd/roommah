import { Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import { StatusBadge } from '@/components/app/status-badge';
import { usePermissions } from '@/hooks/use-permissions';
import { show as account } from '@/routes/finance/city-ledger/companies';
import { show } from '@/routes/reservations';
export type Due = {
    company_id: number | null;
    company: string;
    reservation_id: number;
    reference: string;
    arrival: string;
    stage: string;
    amount_due: string;
    due_at: string;
    overdue: boolean;
    last_reminder: string | null;
    reminded_at: string | null;
};
export function DueBookings({
    rows,
    property,
}: {
    rows: Due[];
    property: string;
}) {
    const { can } = usePermissions();
    return (
        <Records
            title="Payments due"
            rows={rows}
            identify={(r) => r.reservation_id}
            empty="No outstanding stages for bookings on payment schedules."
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
                Company: (r) =>
                    r.company_id ? (
                        <Link
                            className="underline"
                            href={account([property, r.company_id])}
                        >
                            {r.company}
                        </Link>
                    ) : (
                        r.company
                    ),
                Arrival: (r) => <DateText value={r.arrival} />,
                Stage: (r) => r.stage,
                Due: (r) => <DateText value={r.due_at} />,
                Amount: (r) => <PropertyMoney amount={r.amount_due} />,
                Status: (r) => (
                    <StatusBadge tone={r.overdue ? 'danger' : 'neutral'}>
                        {r.overdue ? 'Overdue' : 'Upcoming'}
                    </StatusBadge>
                ),
                'Latest notice': (r) =>
                    r.reminded_at ? (
                        <>
                            {r.last_reminder} ·{' '}
                            <DateText value={r.reminded_at} />
                        </>
                    ) : (
                        'None sent'
                    ),
            }}
        />
    );
}
