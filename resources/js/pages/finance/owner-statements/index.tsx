import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { OfficePage } from '@/components/app/office-page';
import { QueryForm } from '@/components/app/query-form';
import { RecordDetails } from '@/components/app/record-details';
import { PropertyMoney } from '@/components/app/property-money';
import { Button } from '@/components/ui/button';
import { OwnerDirectory } from '@/features/finance/owner-statements/owner-directory';
import type { Directory } from '@/features/finance/owner-statements/types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { options, type Option } from '@/lib/options';
import { index, issueAll } from '@/routes/finance/owner-statements';
import { index as costs } from '@/routes/finance/property-costs';
export default function Index({
    page: p,
    statuses,
    canManage,
}: {
    page: Directory;
    statuses: Option[];
    canManage: boolean;
}) {
    const { propertyCode: property, editable } = useSetupAccess(
        'owner_statements.manage',
    );
    return (
        <OfficePage
            title="Owner statements"
            description="Current calculation by owner. Open a statement to inspect its frozen revisions."
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link
                            href={costs(property, {
                                query: { month: p.month },
                            })}
                        >
                            Property costs ({p.costCount})
                        </Link>
                    </Button>
                    {editable &&
                        canManage &&
                        p.rows.some((r) =>
                            ['not_issued', 'out_of_date'].includes(r.status),
                        ) && (
                            <ActionDialog
                                route={issueAll([property, p.month])}
                                title="Issue all"
                                description={
                                    'Issue new and out-of-date statements for ' +
                                    p.month +
                                    '? Voided statements are skipped. An individual refusal does not undo other issues.'
                                }
                            />
                        )}
                </div>
            }
        >
            <QueryForm
                url={index.url(property)}
                values={{ month: p.month }}
                fields={[
                    {
                        name: 'month',
                        label: 'Statement month',
                        options: options(p.months),
                    },
                ]}
            />
            <RecordDetails
                items={{
                    Revenue: <PropertyMoney amount={p.totalRevenue} />,
                    Costs: <PropertyMoney amount={p.totalCosts} />,
                    Owners: <PropertyMoney amount={p.totalOwnerAmount} />,
                    Operator: <PropertyMoney amount={p.totalOperatorAmount} />,
                    'Unconfirmed nights': p.unconfirmedNights,
                }}
            />
            <OwnerDirectory page={p} property={property} statuses={statuses} />
        </OfficePage>
    );
}
