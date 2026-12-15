import { Link } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { QueryForm } from '@/components/app/query-form';
import { CostDialog } from '@/features/finance/property-costs/cost-dialog';
import { CostTable } from '@/features/finance/property-costs/cost-table';
import type { Costs } from '@/features/finance/property-costs/types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index } from '@/routes/finance/property-costs';
import { index as statements } from '@/routes/finance/owner-statements';
export default function Index(props: Costs) {
    const { editable, propertyCode: property } = useSetupAccess(
        'owner_statements.manage',
    );
    const manage = editable && props.canManage;
    return (
        <OfficePage
            title="Property costs"
            description="Costs shared between units. Choose a month to see applicable costs only."
            actions={
                <div className="flex items-center gap-3 text-sm">
                    <Link className="underline" href={statements(property)}>
                        Owner statements
                    </Link>
                    {manage && <CostDialog data={props} property={property} />}
                </div>
            }
        >
            <QueryForm
                url={index.url(property)}
                values={{ month: props.month ?? '' }}
                fields={[{ name: 'month', type: 'month', label: 'Applies in' }]}
            />
            {props.month && (
                <Link className="text-sm underline" href={index(property)}>
                    Show all including archived
                </Link>
            )}
            <CostTable data={props} property={property} manage={manage} />
        </OfficePage>
    );
}
