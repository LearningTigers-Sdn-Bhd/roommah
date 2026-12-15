import { Link } from '@inertiajs/react';
import { LedgerTabs } from '@/features/city-ledger/ledger-tabs';
import { OfficePage } from '@/components/app/office-page';
import { QueryForm } from '@/components/app/query-form';
import { DocumentList } from '@/features/city-ledger/document-list';
import type { DocumentRow } from '@/features/city-ledger/invoice-types';
import { usePermissions } from '@/hooks/use-permissions';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { options, type Option } from '@/lib/options';
import { index } from '@/routes/finance/city-ledger/invoices';
import { index as reservations } from '@/routes/reservations';
export default function Index({
    invoices,
    types,
    statuses,
    filters,
}: {
    invoices: DocumentRow[];
    types: Option[];
    statuses: Option[];
    filters: Record<string, string>;
}) {
    const { propertyCode, editable } = useSetupAccess('city-ledger.invoice');
    const { can } = usePermissions();
    return (
        <OfficePage
            title="Invoices and credit notes"
            description="Latest 500 matching documents. To issue an invoice, open the company-paid folio on a reservation."
            actions={
                editable &&
                can('reservations.view') && (
                    <Link
                        className="text-sm underline"
                        href={reservations(propertyCode)}
                    >
                        Find reservation
                    </Link>
                )
            }
        >
            <LedgerTabs />
            <QueryForm
                url={index.url(propertyCode)}
                values={filters}
                fields={[
                    { name: 'search', label: 'Number or company' },
                    {
                        name: 'type',
                        label: 'Type',
                        options: { '': 'All documents', ...options(types) },
                    },
                    {
                        name: 'status',
                        label: 'Status',
                        options: { '': 'All statuses', ...options(statuses) },
                    },
                ]}
            />
            <DocumentList property={propertyCode} rows={invoices} />
        </OfficePage>
    );
}
