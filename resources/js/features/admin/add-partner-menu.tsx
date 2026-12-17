import { Link } from '@inertiajs/react';
import { ChevronDown, KeyRound, ListPlus, Mail, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { AddPartnerDialog } from '@/features/admin/add-partner-dialog';
import { InvitePartnerDialog } from '@/features/admin/invite-partner-dialog';
import { create as bulk } from '@/routes/admin/partners/bulk';

/** `onAdded` gets the sign-in message of a partner added with a password. */
export function AddPartnerMenu({
    onAdded,
}: {
    onAdded: (message: string) => void;
}) {
    const [dialog, setDialog] = useState<'invite' | 'password' | null>(null);

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button className="h-10 rounded-lg">
                        <Plus />
                        Add partner
                        <ChevronDown />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuItem onSelect={() => setDialog('invite')}>
                        <Mail />
                        Invite by email
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => setDialog('password')}>
                        <KeyRound />
                        Add with temporary password
                    </DropdownMenuItem>
                    <DropdownMenuItem asChild>
                        <Link href={bulk()}>
                            <ListPlus />
                            Bulk add
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <InvitePartnerDialog
                open={dialog === 'invite'}
                onOpenChange={(open) => setDialog(open ? 'invite' : null)}
            />
            <AddPartnerDialog
                open={dialog === 'password'}
                onClose={() => setDialog(null)}
                onAdded={onAdded}
            />
        </>
    );
}
