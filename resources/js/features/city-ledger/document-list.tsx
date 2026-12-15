import { Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Records } from '@/components/app/records';
import { StatusBadge } from '@/components/app/status-badge';
import type { DocumentRow } from '@/features/city-ledger/invoice-types';
import { show as company } from '@/routes/finance/city-ledger/companies';
import { show, pdf } from '@/routes/finance/city-ledger/invoices';
export function DocumentList({
    property,
    rows,
}: {
    property: string;
    rows: DocumentRow[];
}) {
    return (
        <Records
            title="Invoices or credit notes"
            empty="Try another number, company or status."
            rows={rows}
            identify={(r) => r.id}
            columns={{
                Document: (r) => (
                    <Link className="underline" href={show([property, r.id])}>
                        {r.number}
                    </Link>
                ),
                Type: (r) => r.typeLabel,
                Company: (r) => (
                    <Link
                        className="underline"
                        href={company([property, r.companyId])}
                    >
                        {r.companyName}
                    </Link>
                ),
                Issued: (r) => <DateText value={r.issuedOn} />,
                Due: (r) => r.dueOn && <DateText value={r.dueOn} />,
                Amount: (r) => <PropertyMoney amount={r.amount} />,
                Balance: (r) => <PropertyMoney amount={r.balance} />,
                Status: (r) => (
                    <StatusBadge tone={r.overdue ? 'danger' : 'neutral'}>
                        {r.overdue ? 'Overdue' : r.statusLabel}
                    </StatusBadge>
                ),
                Download: (r) => (
                    <a className="underline" href={pdf.url([property, r.id])}>
                        PDF
                    </a>
                ),
            }}
        />
    );
}
