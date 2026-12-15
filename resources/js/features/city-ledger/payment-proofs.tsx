import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import type { Payments } from '@/features/city-ledger/payment-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { usePermissions } from '@/hooks/use-permissions';
import { show as invoice } from '@/routes/finance/city-ledger/invoices';
import { accept, file, reject } from '@/routes/finance/city-ledger/proofs';
import { show } from '@/routes/reservations';
export function PaymentProofs({
    slips,
    methods,
}: Pick<Payments, 'slips' | 'methods'>) {
    const { editable, propertyCode: property } = useSetupAccess(
        'payment-proof.review',
    );
    const { can } = usePermissions();
    const transfers = methods.filter((m) => m.type === 'bank_transfer');
    return (
        <Records
            title="Payment proofs"
            rows={slips}
            identify={(s) => s.id}
            columns={{
                Slip: (s) => (
                    <a
                        target="_blank"
                        rel="noreferrer"
                        className="underline"
                        href={file.url([property, s.id])}
                    >
                        Review #{s.id}
                    </a>
                ),
                Sent: (s) => <DateText value={s.sent_on} />,
                'Sent by': (s) => s.sent_by,
                Amount: (s) => <PropertyMoney amount={s.amount} />,
                Bank: (s) => s.bank,
                Reference: (s) => s.reference,
                Target: (s) =>
                    s.invoice_id ? (
                        <Link
                            className="underline"
                            href={invoice([property, s.invoice_id])}
                        >
                            {s.invoice_number}
                        </Link>
                    ) : s.reservation_id && can('reservations.view') ? (
                        <Link
                            className="underline"
                            href={show([property, s.reservation_id])}
                        >
                            Booking #{s.reservation_id}
                        </Link>
                    ) : (
                        'Company'
                    ),
                Status: (s) =>
                    [s.status_label, s.reject_reason]
                        .filter(Boolean)
                        .join(' · '),
                Actions: (s) =>
                    editable &&
                    s.status === 'submitted' && (
                        <div className="flex gap-2">
                            {transfers.length ? (
                                <ActionDialog
                                    title="Accept slip"
                                    description={
                                        'Record payment from proof #' +
                                        s.id +
                                        ' on the matching folio or company account? Verify the transfer first.'
                                    }
                                    fields={[
                                        {
                                            name: 'payment_method_id',
                                            label: 'Bank transfer method',
                                            options: {
                                                '': 'Automatic',
                                                ...Object.fromEntries(
                                                    transfers.map((m) => [
                                                        m.id,
                                                        m.name,
                                                    ]),
                                                ),
                                            },
                                        },
                                    ]}
                                    route={accept([property, s.id])}
                                    confirm="Record payment"
                                >
                                    <PropertyMoney amount={s.amount} />
                                </ActionDialog>
                            ) : (
                                <span>
                                    Configure a bank transfer method first.
                                </span>
                            )}
                            <ActionDialog
                                title="Reject slip"
                                description={
                                    'Reject proof #' +
                                    s.id +
                                    '? The company will see this reason.'
                                }
                                route={reject([property, s.id])}
                                fields={[
                                    {
                                        name: 'reason',
                                        label: 'Reason',
                                        type: 'textarea',
                                        required: true,
                                        maxLength: 500,
                                    },
                                ]}
                            />
                        </div>
                    ),
            }}
        />
    );
}
