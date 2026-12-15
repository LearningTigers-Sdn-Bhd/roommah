import { Link } from '@inertiajs/react';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { SubmissionStatus } from '@/features/finance/e-invoices/submission-status';
import { scopes, type Submission } from '@/features/finance/e-invoices/types';
import { show } from '@/routes/finance/e-invoices';
export function SubmissionTable({
    rows,
    property,
}: {
    rows: Submission[];
    property: string;
}) {
    return (
        <DataTable
            label="E-invoices"
            data={rows}
            getRowId={(row) => String(row.id)}
            columns={[
                {
                    header: 'Document',
                    cell: ({ row: { original: r } }) => (
                        <Link
                            className="underline"
                            href={show([property, r.id])}
                        >
                            {r.document_number}
                        </Link>
                    ),
                },
                {
                    header: 'Source',
                    cell: ({ row }) => scopes[row.original.scope],
                },
                {
                    header: 'Status',
                    cell: ({ row }) => (
                        <SubmissionStatus status={row.original.status} />
                    ),
                },
                {
                    header: 'Sent',
                    cell: ({ row }) =>
                        row.original.sent_at ? (
                            <DateText value={row.original.sent_at} />
                        ) : (
                            '—'
                        ),
                },
                {
                    header: 'Total',
                    cell: ({ row }) => (
                        <PropertyMoney amount={row.original.total_amount} />
                    ),
                },
                {
                    header: 'Tax',
                    cell: ({ row }) => (
                        <PropertyMoney amount={row.original.tax_amount} />
                    ),
                },
            ]}
        />
    );
}
