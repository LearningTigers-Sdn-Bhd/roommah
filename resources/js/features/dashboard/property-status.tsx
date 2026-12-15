import { StatusBadge } from '@/components/app/status-badge';
const display = {
    onboarding: ['neutral', 'In setup'],
    pending_approval: ['warning', 'Pending approval'],
    live: ['success', 'Live'],
    suspended: ['danger', 'Suspended'],
} as const;
export function PropertyStatus({
    status,
}: {
    status: App.Enums.Property.PropertyStatus;
}) {
    const [tone, label] = display[status];
    return <StatusBadge tone={tone}>{label}</StatusBadge>;
}
