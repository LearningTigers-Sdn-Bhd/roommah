import { PropertyShell } from '@/features/admin/property-shell';
import type { Navigation } from '@/features/admin/property-header';
import { OtaAccounts, type OtaData } from '@/features/admin/ota-accounts';
export default function OtaChecklistPage({
    propertyNav,
    ota,
    canReveal,
    adminRequiresTwoFactor,
}: {
    propertyNav: Navigation;
    ota: OtaData;
    canReveal: boolean;
    adminRequiresTwoFactor?: boolean;
}) {
    return (
        <PropertyShell tab="ota">
            <OtaAccounts
                key={propertyNav.code}
                admin
                code={propertyNav.code}
                ota={ota}
                hasChannels={propertyNav.channels}
                canReveal={canReveal}
                readOnly={adminRequiresTwoFactor}
            />
        </PropertyShell>
    );
}
