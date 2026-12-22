import { User } from 'lucide-react';
import { statusLabels, type ChatRow } from '@/features/guest-chats/types';
import { cn } from '@/lib/utils';

const dots = {
    waiting: 'bg-amber-500',
    resolved: 'bg-emerald-500',
    assistant: 'bg-primary',
    closed: 'bg-muted-foreground',
};

/** Initials when the guest is known, with a dot for the chat's status. */
export function ChatAvatar({ row }: { row: ChatRow }) {
    const initials = row.guestName
        ?.split(/\s+/)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
    return (
        <span className="relative grid size-10 shrink-0 place-items-center rounded-full bg-primary/10 text-sm font-semibold text-primary">
            {initials || <User aria-hidden className="size-4" />}
            <span
                title={statusLabels[row.status].label}
                className={cn(
                    'absolute -right-0.5 -bottom-0.5 size-3 rounded-full border-2 border-card',
                    dots[row.status],
                )}
            />
        </span>
    );
}
