import { PropertyNotice } from '@/features/dashboard/property-notice';
export default function Suspended({
    property,
}: {
    property: App.Data.Property.CurrentPropertyData;
}) {
    return (
        <PropertyNotice
            property={property}
            title="Property suspended"
            message="Access to this property is paused. Contact Roommah support to restore access or choose another property."
        />
    );
}
