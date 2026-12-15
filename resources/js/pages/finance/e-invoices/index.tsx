import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { OfficePage } from '@/components/app/office-page';
import { PageLinks, type Pagination } from '@/components/app/page-links';
import { QueryForm } from '@/components/app/query-form';
import { Button } from '@/components/ui/button';
import { SubmissionTable } from '@/features/finance/e-invoices/submission-table';
import {
    scopes,
    statuses,
    type Submission,
} from '@/features/finance/e-invoices/types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index } from '@/routes/finance/e-invoices';
import { store } from '@/routes/finance/e-invoices/monthly';
import { edit } from '@/routes/finance/e-invoices/settings';
export default function Index({
    submissions,
    filters,
}: {
    submissions: Pagination & { data: Submission[] };
    filters: Record<string, string>;
}) {
    const { propertyCode: property, editable } =
        useSetupAccess('einvoice.manage');
    return (
        <OfficePage
            title="E-invoices"
            description="Submit individual documents from closed company folios or city ledger invoices. Check uncertain submissions before sending again."
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <Link href={edit(property)}>Settings</Link>
                    </Button>
                    {editable && (
                        <ActionDialog
                            title="Monthly summary"
                            description="Send eligible stays for this month to LHDN. Check pending documents first. Stays over RM 10,000 require individual submission."
                            fields={[
                                {
                                    name: 'month',
                                    type: 'month',
                                    label: 'Month',
                                    required: true,
                                },
                            ]}
                            route={store(property)}
                            confirm="Send monthly summary"
                        />
                    )}
                </div>
            }
        >
            <QueryForm
                url={index.url(property)}
                values={filters}
                fields={[
                    { name: 'search', label: 'Document number' },
                    {
                        name: 'status',
                        label: 'Status',
                        options: { '': 'All statuses', ...statuses },
                    },
                    {
                        name: 'scope',
                        label: 'Source',
                        options: { '': 'All sources', ...scopes },
                    },
                ]}
            />
            <SubmissionTable rows={submissions.data} property={property} />
            <PageLinks
                pagination={submissions}
                href={(page) =>
                    index.url(property, { query: { ...filters, page } })
                }
            />
        </OfficePage>
    );
}
