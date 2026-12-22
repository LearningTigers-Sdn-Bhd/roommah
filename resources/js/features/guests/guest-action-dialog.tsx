import { ConfirmDialog } from '@/features/guests/confirm-dialog';
import anonymize from '@/routes/guests/anonymize';
import blacklist from '@/routes/guests/blacklist';

export type GuestAction = 'blacklist' | 'unblacklist' | 'archive';

export function GuestActionDialog({
    action,
    property,
    guest,
    onClose,
}: {
    action: GuestAction | null;
    property: string;
    guest: { id: number; fullName: string };
    onClose: () => void;
}) {
    if (!action) return null;
    const params = { property, guest: guest.id };
    const shared = { open: true, onClose };

    if (action === 'blacklist')
        return (
            <ConfirmDialog
                {...shared}
                reason
                destructive
                title={'Blacklist ' + guest.fullName + '?'}
                description="Staff see a warning and your reason whenever they pick this guest. You can remove it later."
                route={blacklist.store(params)}
                confirm="Blacklist guest"
            />
        );
    if (action === 'unblacklist')
        return (
            <ConfirmDialog
                {...shared}
                title={'Remove ' + guest.fullName + ' from the blacklist?'}
                description="The reason is cleared. The change stays in the activity log."
                route={blacklist.destroy(params)}
                confirm="Remove from blacklist"
            />
        );
    return (
        <ConfirmDialog
            {...shared}
            typed
            destructive
            title={'Archive ' + guest.fullName + '?'}
            description="Name, contact details, address, notes, tags and ID documents are deleted for good. Stays and payments are kept. This cannot be undone."
            route={anonymize.store(params)}
            confirm="Archive guest"
        />
    );
}
