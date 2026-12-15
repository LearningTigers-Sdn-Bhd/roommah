import { Link } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import {
    SupplierForm,
    type Settings,
} from '@/features/finance/e-invoices/supplier-form';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index } from '@/routes/finance/e-invoices';
export default function SettingsPage({ settings }: { settings: Settings }) {
    const { propertyCode, editable } = useSetupAccess('einvoice.manage');
    return (
        <OfficePage
            title="E-invoice settings"
            parent={{ title: 'E-invoices', href: index(propertyCode) }}
            actions={
                <Link className="underline" href={index(propertyCode)}>
                    Submissions
                </Link>
            }
            description="Configure the supplier and MyInvois connection. Production sends legal documents to LHDN."
        >
            <SupplierForm
                settings={settings}
                property={propertyCode}
                editable={editable}
            />
        </OfficePage>
    );
}
