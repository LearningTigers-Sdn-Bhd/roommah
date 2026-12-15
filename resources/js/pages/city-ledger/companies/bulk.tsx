import { Link } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { BulkCompanies } from '@/features/city-ledger/bulk-companies';
import type { CompanyOptions } from '@/features/city-ledger/company-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index } from '@/routes/finance/city-ledger/companies';
export default function Bulk(props: CompanyOptions) {
    const { propertyCode: property, editable } =
        useSetupAccess('company.manage');
    return (
        <OfficePage
            title="Add companies in bulk"
            description="Up to 200 companies. Each portal email receives an invitation."
            parent={{ title: 'Companies', href: index(property) }}
            actions={
                <Link className="underline" href={index(property)}>
                    Companies
                </Link>
            }
        >
            {editable ? (
                <BulkCompanies choices={props} property={property} />
            ) : (
                <p>Company changes are not available in this session.</p>
            )}
        </OfficePage>
    );
}
