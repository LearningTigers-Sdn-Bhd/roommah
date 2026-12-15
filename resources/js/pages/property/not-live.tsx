import { PropertyNotice } from '@/features/dashboard/property-notice';
export default function NotLive({
    property,
    onboardingUrl,
}: {
    property: App.Data.Property.CurrentPropertyData;
    onboardingUrl: string | null;
}) {
    return (
        <PropertyNotice
            property={property}
            onboardingUrl={onboardingUrl}
            title="Property not live yet"
            message={
                property.status === 'pending_approval'
                    ? 'Setup is under review. Daily operations will open after approval.'
                    : onboardingUrl
                      ? 'Complete setup and submit the property for approval to start daily operations.'
                      : 'Ask the property owner to complete setup before starting daily operations.'
            }
        />
    );
}
