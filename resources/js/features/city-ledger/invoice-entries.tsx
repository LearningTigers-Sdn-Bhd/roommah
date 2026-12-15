import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import type { InvoiceProps } from '@/features/city-ledger/invoice-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { receipt } from '@/routes/finance/city-ledger/companies/payments';
import { reverse } from '@/routes/finance/city-ledger/companies/payments/allocations';
import { show } from '@/routes/finance/city-ledger/invoices';
export function InvoiceEntries({
    invoice: i,
    canReverseAllocations,
}: InvoiceProps) {
    const { editable, propertyCode: property } = useSetupAccess(
        'city-ledger.allocate',
    );
    if (i.type !== 'invoice') return null;
    return (
        <>
            <h2 className="font-semibold">Issued lines</h2>
            <Records
                title="Invoice lines"
                rows={i.lines}
                columns={{
                    Description: (r) => r.description,
                    Amount: (r) => <PropertyMoney amount={r.amount} />,
                }}
            />
            <h2 className="font-semibold">Credit notes</h2>
            <Records
                title="Credit notes"
                rows={i.creditNotes}
                identify={(r) => r.id}
                columns={{
                    Note: (r) => (
                        <Link
                            className="underline"
                            href={show([property, r.id])}
                        >
                            {r.number}
                        </Link>
                    ),
                    Issued: (r) => <DateText value={r.issuedOn} />,
                    Reason: (r) => r.reason,
                    Amount: (r) => <PropertyMoney amount={r.amount} />,
                    Status: (r) => r.status,
                }}
            />
            <h2 className="font-semibold">Active allocations</h2>
            <Records
                title="Allocations"
                rows={i.allocations}
                identify={(r) => r.id}
                columns={{
                    Receipt: (r) => (
                        <a
                            className="underline"
                            href={receipt.url([
                                property,
                                i.companyId,
                                r.paymentId,
                            ])}
                        >
                            {r.receipt} · PDF
                        </a>
                    ),
                    Received: (r) => <DateText value={r.receivedOn} />,
                    Amount: (r) => <PropertyMoney amount={r.amount} />,
                    Action: (r) =>
                        editable && canReverseAllocations ? (
                            <ActionDialog
                                title="Reverse allocation"
                                description={
                                    'Release this allocation from ' +
                                    r.receipt +
                                    ' on ' +
                                    i.number +
                                    '? The payment stays on account.'
                                }
                                fields={[
                                    {
                                        name: 'reason',
                                        label: 'Reason',
                                        type: 'textarea',
                                        maxLength: 500,
                                        required: true,
                                    },
                                ]}
                                route={reverse([
                                    property,
                                    i.companyId,
                                    r.paymentId,
                                    r.id,
                                ])}
                            >
                                <PropertyMoney amount={r.amount} />
                            </ActionDialog>
                        ) : (
                            'Recorded'
                        ),
                }}
            />
        </>
    );
}
