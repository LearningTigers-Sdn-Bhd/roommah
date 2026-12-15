import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { RecordDetails } from '@/components/app/record-details';
import { StatusBadge } from '@/components/app/status-badge';
import { InvoiceActions } from '@/features/city-ledger/invoice-actions';
import { InvoiceEntries } from '@/features/city-ledger/invoice-entries';
import type { InvoiceProps } from '@/features/city-ledger/invoice-types';
import { usePermissions } from '@/hooks/use-permissions';
import { index, show } from '@/routes/finance/city-ledger/invoices';
import { show as company } from '@/routes/finance/city-ledger/companies';
import { folio } from '@/routes/reservations';
export default function Show(props: InvoiceProps) {
    const i = props.invoice;
    const property = usePage().props.currentProperty!.code;
    const { can } = usePermissions();
    return (
        <OfficePage
            title={i.typeLabel + ' ' + i.number}
            parent={{ title: 'Invoices', href: index(property) }}
            description={i.reason}
            actions={<InvoiceActions {...props} />}
        >
            <div className="flex flex-wrap gap-4 text-sm">
                <Link className="underline" href={index(property)}>
                    All invoices
                </Link>
                <Link
                    className="underline"
                    href={company([property, i.companyId])}
                >
                    {i.companyName}
                </Link>
                {i.reservationId && can('reservations.view') && (
                    <Link
                        className="underline"
                        href={folio([property, i.reservationId], {
                            query: { folio: i.folioId },
                        })}
                    >
                        Folio {i.folioNumber}
                    </Link>
                )}
                {i.originalId && (
                    <Link
                        className="underline"
                        href={show([property, i.originalId])}
                    >
                        Original invoice
                    </Link>
                )}
            </div>
            <RecordDetails
                items={{
                    Status: (
                        <StatusBadge tone={i.overdue ? 'danger' : 'neutral'}>
                            {i.overdue ? 'Overdue' : i.statusLabel}
                        </StatusBadge>
                    ),
                    Issued: <DateText value={i.issuedOn} />,
                    Due: i.dueOn && <DateText value={i.dueOn} />,
                    Amount: <PropertyMoney amount={i.amount} />,
                    Credited: <PropertyMoney amount={i.credited} />,
                    Balance: <PropertyMoney amount={i.balance} />,
                }}
            />
            {i.blockedBy.map((reason) => (
                <p
                    key={reason}
                    role="status"
                    className="rounded-lg bg-muted p-3 text-sm"
                >
                    {reason}
                </p>
            ))}
            <InvoiceEntries {...props} />
        </OfficePage>
    );
}
