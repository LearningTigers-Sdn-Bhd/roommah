import { usePage } from '@inertiajs/react';
import { LedgerTabs } from '@/features/city-ledger/ledger-tabs';
import { OfficePage } from '@/components/app/office-page';
import { QueryForm } from '@/components/app/query-form';
import { EmptyState } from '@/components/app/empty-state';
import { Button } from '@/components/ui/button';
import { AgingTable } from '@/features/city-ledger/aging-table';
import type { AgingRow } from '@/features/city-ledger/payment-types';
import { aging } from '@/routes/finance/city-ledger';
import { csv, pdf } from '@/routes/finance/city-ledger/aging';
export default function Aging({
    report,
}: {
    report: { asAt: string; rows: AgingRow[]; totals: AgingRow };
}) {
    const property = usePage().props.currentProperty!.code;
    const query = { as_at: report.asAt };
    return (
        <OfficePage
            title="Receivables aging"
            description="Open balances by age, including unallocated credits."
            actions={
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <a href={csv.url(property, { query })}>CSV</a>
                    </Button>
                    <Button asChild variant="outline">
                        <a href={pdf.url(property, { query })}>PDF</a>
                    </Button>
                </div>
            }
        >
            <LedgerTabs />
            <QueryForm
                url={aging.url(property)}
                values={query}
                fields={[
                    {
                        name: 'as_at',
                        type: 'date',
                        label: 'As at',
                        required: true,
                    },
                ]}
            />
            {!report.rows.length && (
                <EmptyState title="No balances for this date" />
            )}
            <AgingTable
                rows={[...report.rows, report.totals]}
                asAt={report.asAt}
            />
        </OfficePage>
    );
}
