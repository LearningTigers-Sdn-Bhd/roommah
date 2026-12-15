import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import { AllocatePayment } from '@/features/city-ledger/allocate-payment';
import type { Payments } from '@/features/city-ledger/payment-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import {
    receipt,
    voidMethod,
} from '@/routes/finance/city-ledger/companies/payments';
import { reverse } from '@/routes/finance/city-ledger/companies/payments/allocations';
import { show } from '@/routes/finance/city-ledger/invoices';
export function PaymentList({
    company: { id: company },
    payments,
    openInvoices,
}: Payments) {
    const { editable, propertyCode: property } = useSetupAccess(
        'city-ledger.payment',
    );
    const { editable: allocate } = useSetupAccess('city-ledger.allocate');
    return (
        <>
            <Records
                title="Payments"
                rows={payments}
                identify={(r) => r.id}
                columns={{
                    Receipt: (r) => (
                        <a
                            className="underline"
                            href={receipt.url([property, company, r.id])}
                        >
                            {r.receiptNumber} · PDF
                        </a>
                    ),
                    Received: (r) => <DateText value={r.receivedOn} />,
                    Method: (r) => r.method,
                    Reference: (r) => r.reference,
                    Amount: (r) => <PropertyMoney amount={r.amount} />,
                    Unallocated: (r) => (
                        <PropertyMoney amount={r.unallocated} />
                    ),
                    Status: (r) => r.statusLabel,
                    Actions: (r) =>
                        !r.voided && (
                            <div className="flex gap-2">
                                {allocate &&
                                    openInvoices.length > 0 &&
                                    r.unallocated !== '0.00' && (
                                        <AllocatePayment
                                            payment={r}
                                            invoices={openInvoices}
                                            property={property}
                                            company={company}
                                        />
                                    )}
                                {editable && !r.allocations.length && (
                                    <ActionDialog
                                        title="Void payment"
                                        description={
                                            'Reverse receipt ' +
                                            r.receiptNumber +
                                            '? The original receipt remains in history.'
                                        }
                                        route={voidMethod([
                                            property,
                                            company,
                                            r.id,
                                        ])}
                                    >
                                        <PropertyMoney amount={r.amount} />
                                    </ActionDialog>
                                )}
                            </div>
                        ),
                }}
            />
            <h2 className="font-semibold">Active allocations</h2>
            <Records
                title="Active allocations"
                rows={payments.flatMap((p) =>
                    p.allocations.map((a) => ({
                        ...a,
                        payment: p.id,
                        receipt: p.receiptNumber,
                    })),
                )}
                identify={(a) => a.id}
                columns={{
                    Receipt: (a) => a.receipt,
                    Invoice: (a) => (
                        <Link
                            className="underline"
                            href={show([property, a.invoiceId])}
                        >
                            {a.number}
                        </Link>
                    ),
                    Applied: (a) => <PropertyMoney amount={a.amount} />,
                    Action: (a) =>
                        allocate ? (
                            <ActionDialog
                                title="Reverse allocation"
                                description={
                                    'Return the amount applied to ' +
                                    a.number +
                                    ' to company credit?'
                                }
                                fields={[
                                    {
                                        name: 'reason',
                                        type: 'textarea',
                                        label: 'Reason',
                                        maxLength: 500,
                                        required: true,
                                    },
                                ]}
                                route={reverse([
                                    property,
                                    company,
                                    a.payment,
                                    a.id,
                                ])}
                            >
                                <PropertyMoney amount={a.amount} />
                            </ActionDialog>
                        ) : (
                            'Recorded'
                        ),
                }}
            />
            <h2 className="font-semibold">Open invoices</h2>
            <Records
                title="Open invoices"
                rows={openInvoices}
                identify={(r) => r.id}
                columns={{
                    Invoice: (r) => (
                        <Link
                            className="underline"
                            href={show([property, r.id])}
                        >
                            {r.number}
                        </Link>
                    ),
                    Due: (r) => r.dueOn && <DateText value={r.dueOn} />,
                    Balance: (r) => <PropertyMoney amount={r.balance} />,
                }}
            />
        </>
    );
}
