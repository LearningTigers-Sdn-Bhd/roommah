import { Link } from '@inertiajs/react';
import { ChevronDown, KeyRound, ListPlus, Mail, Plus } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { AddPartnerDialog } from '@/features/admin/add-partner-dialog';
import { InvitePartnerDialog } from '@/features/admin/invite-partner-dialog';
import { create as bulk } from '@/routes/admin/partners/bulk';

const item = 'cursor-pointer items-start gap-3 rounded-lg p-2.5';

function Choice({
    icon: Icon,
    title,
    hint,
}: {
    icon: LucideIcon;
    title: string;
    hint: string;
}) {
    return (
        <>
            <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10">
                <Icon className="text-primary!" />
            </span>
            <span className="grid gap-0.5">
                <span className="font-medium text-foreground">{title}</span>
                <span className="text-xs leading-4 text-muted-foreground">
                    {hint}
                </span>
            </span>
        </>
    );
}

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
                <DropdownMenuContent
                    align="end"
                    className="w-80 rounded-xl p-1.5"
                >
                    <DropdownMenuItem
                        className={item}
                        onSelect={() => setDialog('invite')}
                    >
                        <Choice
                            icon={Mail}
                            title="Invite by email"
                            hint="They get a link and set their own password."
                        />
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        className={item}
                        onSelect={() => setDialog('password')}
                    >
                        <Choice
                            icon={KeyRound}
                            title="Add with temporary password"
                            hint="You pass on the sign-in details yourself."
                        />
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild className={item}>
                        <Link href={bulk()}>
                            <Choice
                                icon={ListPlus}
                                title="Bulk add"
                                hint="Type or upload many partners at once."
                            />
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
