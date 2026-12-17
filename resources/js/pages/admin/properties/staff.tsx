import { PropertyShell } from '@/features/admin/property-shell';
import type { Navigation } from '@/features/admin/property-header';
import {
    PropertyStaff,
    type StaffMember,
} from '@/features/admin/property-staff';
export default function StaffPage(props: {
    propertyNav: Navigation;
    adminRequiresTwoFactor?: boolean;
    staff: StaffMember[];
}) {
    return (
        <PropertyShell tab="staff">
            <PropertyStaff
                ownerAction={props.propertyNav.ownerAction}
                code={props.propertyNav.code}
                people={props.staff}
            />
        </PropertyShell>
    );
}
