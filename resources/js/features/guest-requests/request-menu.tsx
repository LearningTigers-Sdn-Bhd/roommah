import { MoreHorizontal } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    actionLabels,
    type GuestRequest,
    type RequestAction,
} from '@/features/guest-requests/request-table';

export function RequestMenu({
    request,
    actions,
    where,
    onAction,
}: {
    request: GuestRequest;
    actions: RequestAction[];
    where: string;
    onAction: (request: GuestRequest, action: RequestAction) => void;
}) {
    if (actions.length === 0) return null;
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={'More actions for ' + where}
                >
                    <MoreHorizontal />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {actions.map((action) => (
                    <DropdownMenuItem
                        key={action}
                        variant={
                            action === 'cancel' ? 'destructive' : 'default'
                        }
                        onSelect={() => onAction(request, action)}
                    >
                        {actionLabels[action]}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
