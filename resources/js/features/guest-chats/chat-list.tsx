import { BedDouble, DoorOpen, Plug } from 'lucide-react';
import { ChatAvatar } from '@/features/guest-chats/chat-avatar';
import {
    chatName,
    placeLabels,
    statusLabels,
    type ChatRow,
} from '@/features/guest-chats/types';
import { duration, secondsSince } from '@/lib/time-ago';
import { cn } from '@/lib/utils';

const placeIcons: Record<string, typeof Plug> = {
    lobby: DoorOpen,
    stay: BedDouble,
    api: Plug,
};

export function ChatList({
    threads,
    selected,
    onSelect,
}: {
    threads: ChatRow[];
    selected?: string;
    onSelect: (id: string) => void;
}) {
    return (
        <ul className="grid gap-2 p-2">
            {threads.map((row) => {
                const Icon = placeIcons[row.place] ?? Plug;
                const waiting = row.status === 'waiting';
                return (
                    <li key={row.id}>
                        <button
                            type="button"
                            aria-current={
                                selected === row.id ? 'true' : undefined
                            }
                            onClick={() => onSelect(row.id)}
                            className={cn(
                                'flex w-full min-w-0 cursor-pointer gap-3 rounded-xl border bg-card p-3 text-left transition-colors hover:border-primary/40',
                                selected === row.id &&
                                    'border-primary bg-primary/5 ring-1 ring-primary',
                            )}
                        >
                            <ChatAvatar row={row} />
                            <span className="grid min-w-0 flex-1 gap-1">
                                <span className="flex min-w-0 items-baseline justify-between gap-2">
                                    <span className="truncate text-sm font-semibold">
                                        {chatName(row)}
                                    </span>
                                    {row.lastAt && (
                                        <span
                                            className={cn(
                                                'shrink-0 text-xs text-muted-foreground tabular-nums',
                                                waiting &&
                                                    'font-semibold text-amber-700 dark:text-amber-400',
                                            )}
                                            suppressHydrationWarning
                                        >
                                            {duration(secondsSince(row.lastAt))}
                                        </span>
                                    )}
                                </span>
                                <span className="line-clamp-2 text-sm wrap-anywhere text-muted-foreground">
                                    {row.preview ?? 'No message text kept'}
                                </span>
                                <span className="mt-1 flex min-w-0 flex-wrap items-center gap-1.5 text-xs">
                                    {row.roomNumber && (
                                        <span className="rounded-md bg-muted px-1.5 py-0.5 font-medium">
                                            Room {row.roomNumber}
                                        </span>
                                    )}
                                    <span className="flex items-center gap-1 text-muted-foreground">
                                        <Icon aria-hidden className="size-3" />
                                        {placeLabels[row.place]}
                                    </span>
                                    <span className="sr-only">
                                        {statusLabels[row.status].label}
                                    </span>
                                </span>
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}
