import { Link, router } from '@inertiajs/react';
import {
    Ban,
    Ellipsis,
    ShieldCheck,
    Star,
    StarOff,
    UserRound,
    UserX,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    GuestActionDialog,
    type GuestAction,
} from '@/features/guests/guest-action-dialog';
import { usePermissions } from '@/hooks/use-permissions';
import { show } from '@/routes/guests';
import vip from '@/routes/guests/vip';

export function GuestRowActions({
    property,
    guest,
}: {
    property: string;
    guest: App.Data.Guests.GuestRowData;
}) {
    const { can } = usePermissions();
    const [action, setAction] = useState<GuestAction | null>(null);
    const params = { property, guest: guest.id };
    const active = !guest.isAnonymized;

    return (
        <div className="flex justify-end">
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={'Actions for ' + guest.fullName}
                    >
                        <Ellipsis />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-52">
                    <DropdownMenuItem asChild>
                        <Link href={show(params)}>
                            <UserRound /> Open profile
                        </Link>
                    </DropdownMenuItem>
                    {active && can('guests.manage') && (
                        <DropdownMenuItem
                            onSelect={() =>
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
                        </DropdownMenuItem>
                    )}
                    {active && can('guests.blacklist') && (
                        <DropdownMenuItem
                            onSelect={() =>
                                setAction(
                                    guest.isBlacklisted
                                        ? 'unblacklist'
                                        : 'blacklist',
                                )
                            }
                        >
                            {guest.isBlacklisted ? <ShieldCheck /> : <Ban />}
                            {guest.isBlacklisted
                                ? 'Remove from blacklist'
                                : 'Blacklist…'}
                        </DropdownMenuItem>
                    )}
                    {active && can('guests.anonymize') && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => setAction('archive')}
                            >
                                <UserX /> Archive…
                            </DropdownMenuItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
            <GuestActionDialog
                action={action}
                property={property}
                guest={guest}
                onClose={() => setAction(null)}
            />
        </div>
    );
}
