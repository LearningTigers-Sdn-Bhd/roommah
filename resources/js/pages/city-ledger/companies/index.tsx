import { Link } from '@inertiajs/react';
import { LedgerTabs } from '@/features/city-ledger/ledger-tabs';
import { OfficePage } from '@/components/app/office-page';
import { QueryForm } from '@/components/app/query-form';
import { Button } from '@/components/ui/button';
import { CompanyActions } from '@/features/city-ledger/company-actions';
import { CompanyDirectory } from '@/features/city-ledger/company-directory';
import type {
    CompanyOptions,
    CompanyRow,
} from '@/features/city-ledger/company-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index } from '@/routes/finance/city-ledger/companies';
import { create } from '@/routes/finance/city-ledger/companies/bulk';
export default function Index(
    props: CompanyOptions & {
        companies: CompanyRow[];
        filters: Record<string, string>;
    },
) {
    const { propertyCode: property, editable } =
        useSetupAccess('company.manage');
    return (
        <OfficePage
            title="Companies"
            description="City ledger accounts, direct billing and credit terms."
            actions={
                editable && (
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={create(property)}>Add in bulk</Link>
                        </Button>
                        <CompanyActions choices={props} />
                    </div>
                )
            }
        >
            <LedgerTabs />
            <QueryForm
                url={index.url(property)}
                values={props.filters}
                fields={[
                    { name: 'search', label: 'Company name' },
                    {
                        name: 'status',
                        label: 'Status',
                        options: {
                            '': 'All companies',
                            active: 'Active',
                            suspended: 'Suspended',
                        },
                    },
                ]}
            />
            <CompanyDirectory rows={props.companies} property={property} />
        </OfficePage>
    );
}
