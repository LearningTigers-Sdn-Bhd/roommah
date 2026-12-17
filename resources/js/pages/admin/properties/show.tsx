import { PropertyShell } from '@/features/admin/property-shell';
import {
    PropertyOverview,
    type OverviewProps,
} from '@/features/admin/property-overview';
export default function PropertyShow(props: OverviewProps) {
    return (
        <PropertyShell tab="overview" logo={props.logo}>
            <PropertyOverview {...props} />
        </PropertyShell>
    );
}
