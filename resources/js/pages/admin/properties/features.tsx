import { PropertyShell } from '@/features/admin/property-shell';
import type { Navigation } from '@/features/admin/property-header';
import {
    PropertyFeaturesCard,
    type PropertyFeatureFlags,
    type Assistant,
} from '@/features/admin/property-features-card';
export default function FeaturesPage(props: {
    propertyNav: Navigation;
    adminRequiresTwoFactor?: boolean;
    features: PropertyFeatureFlags;
    doorAutomation: boolean | null;
    assistant: Assistant | null;
}) {
    return (
        <PropertyShell tab="features">
            <PropertyFeaturesCard
                key={props.propertyNav.code}
                propertyCode={props.propertyNav.code}
                features={props.features}
                doorAutomation={props.doorAutomation}
                assistant={props.assistant}
                locked={Boolean(props.adminRequiresTwoFactor)}
            />
        </PropertyShell>
    );
}
