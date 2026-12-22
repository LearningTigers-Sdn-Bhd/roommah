import { router } from '@inertiajs/react';
import { Ban, ShieldCheck, Star, StarOff, UserX } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    GuestActionDialog,
    type GuestAction,
} from '@/features/guests/guest-action-dialog';
import { usePermissions } from '@/hooks/use-permissions';
import vip from '@/routes/guests/vip';

export function GuestHeaderActions({
    property,
    guest,
}: {
    property: string;
    guest: App.Data.Guests.GuestData;
}) {
    const { can } = usePermissions();
    const [action, setAction] = useState<GuestAction | null>(null);
    const params = { property, guest: guest.id };
    if (guest.anonymizedAt) return null;

    return (
        <>
            {can('guests.anonymize') && (
                <Button variant="ghost" onClick={() => setAction('archive')}>
                    <UserX /> Archive
                </Button>
            )}
            {can('guests.blacklist') && (
                <Button
                    variant="outline"
                    onClick={() =>
                        setAction(
                            guest.blacklistedAt ? 'unblacklist' : 'blacklist',
                        )
                    }
                >
                    {guest.blacklistedAt ? <ShieldCheck /> : <Ban />}
                    {guest.blacklistedAt
                        ? 'Remove from blacklist'
                        : 'Blacklist'}
                </Button>
            )}
            {can('guests.manage') && (
                <Button
                    variant="outline"
                    onClick={() =>
                        router.visit(
                            guest.isVip
                                ? vip.destroy(params)
                                : vip.store(params),
                            { preserveScroll: true },
                        )
                    }
                >
                    {guest.isVip ? <StarOff /> : <Star />}
                    {guest.isVip ? 'Remove VIP' : 'Mark as VIP'}
                </Button>
            )}
            <GuestActionDialog
                action={action}
                property={property}
                guest={guest}
                onClose={() => setAction(null)}
            />
        </>
    );
}
