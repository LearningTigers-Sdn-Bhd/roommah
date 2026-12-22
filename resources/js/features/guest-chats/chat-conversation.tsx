import { http, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Bot,
    CheckCheck,
    ClipboardPlus,
    ExternalLink,
    Phone,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    chatName,
    placeLabels,
    statusLabels,
    type ChatRow,
} from '@/features/guest-chats/types';
import { ChatAvatar } from '@/features/guest-chats/chat-avatar';
import type { Turn } from '@/features/self-check-in/chat';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { usePermissions } from '@/hooks/use-permissions';
import { close, resolve, show } from '@/routes/ai-assistant/inbox';
import { index as requests } from '@/routes/guest-requests';
import { show as reservation } from '@/routes/reservations';

type Detail = { thread: ChatRow; turns: Turn[] };

/** One chat. Staff read it, contact the guest their own way, then mark it resolved. */
export function ChatConversation({
    property,
    id,
    version,
    onBack,
}: {
    property: string;
    id: string;
    /** Changes when the list shows something new, so the messages load again. */
    version: string;
    onBack: () => void;
}) {
    const [detail, setDetail] = useState<Detail>();
    const [failed, setFailed] = useState(false);
    const [changes, setChanges] = useState(0);
    const { send, pending, message } = useGuestRequest();
    const { can } = usePermissions();
    const end = useRef<HTMLDivElement>(null);

    useEffect(() => {
        let current = true;
        setFailed(false);
        http.getClient()
            .request({
                ...show({ property, thread: id }),
                headers: { Accept: 'application/json' },
            })
            .then((response) => {
                if (current) setDetail(JSON.parse(response.data) as Detail);
            })
            .catch(() => {
                if (current) setFailed(true);
            });
        return () => {
            current = false;
        };
    }, [property, id, version, changes]);

    const loaded = detail?.thread.id === id ? detail : undefined;
    const count = loaded?.turns.length;
    useEffect(() => {
        end.current?.scrollIntoView({ block: 'nearest' });
    }, [count]);

    async function change(route: typeof resolve) {
        if (await send(route({ property, thread: id }))) {
            setChanges((value) => value + 1);
            router.reload();
        }
    }

    if (!loaded)
        return (
            <p role="status" className="m-auto p-8 text-muted-foreground">
                {failed
                    ? 'Could not load this chat. Refresh the page and try again.'
                    : 'Loading chat…'}
            </p>
        );
    const { thread, turns } = loaded;
    const status = statusLabels[thread.status];

    return (
        <div className="flex min-h-0 min-w-0 flex-1 flex-col">
            <header className="flex flex-wrap items-center gap-3 border-b p-4">
                <Button
                    variant="ghost"
                    size="icon"
                    className="lg:hidden"
                    aria-label="Back to chats"
                    onClick={onBack}
                >
                    <ArrowLeft />
                </Button>
                <ChatAvatar row={thread} />
                <div className="min-w-0 flex-1">
                    <h2 className="flex flex-wrap items-center gap-2 font-semibold">
                        <span className="truncate">{chatName(thread)}</span>
                        <StatusBadge tone={status.tone}>
                            {status.label}
                        </StatusBadge>
                    </h2>
                    <p className="text-xs text-muted-foreground">
                        {thread.roomNumber &&
                            'Room ' + thread.roomNumber + ' · '}
                        {placeLabels[thread.place]}
                        {thread.resolvedByName &&
                            ' · resolved by ' + thread.resolvedByName}
                    </p>
                </div>
                {message && (
                    <p role="alert" className="w-full text-sm text-destructive">
                        {message}
                    </p>
                )}
            </header>
            <ol
                aria-label="Messages"
                className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto bg-muted/30 p-4 wrap-anywhere whitespace-pre-wrap"
            >
                {turns.length === 0 && (
                    <li className="m-auto text-sm text-muted-foreground">
                        Message text is deleted after 90 days.
                    </li>
                )}
                {turns.map((turn) => (
                    <li key={turn.id} className="grid gap-2">
                        {turn.message && (
                            <div className="mr-auto max-w-[85%]">
                                <p className="rounded-2xl rounded-bl-sm border bg-card px-4 py-2.5 text-sm">
                                    {turn.message}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Guest · <DateText value={turn.at} />
                                </p>
                            </div>
                        )}
                        {turn.reply && (
                            <div className="ml-auto max-w-[85%] justify-items-end text-right">
                                <p className="inline-block rounded-2xl rounded-br-sm bg-primary/10 px-4 py-2.5 text-left text-sm">
                                    {turn.reply}
                                </p>
                                <p className="mt-1 flex items-center justify-end gap-1 text-xs text-muted-foreground">
                                    <Bot aria-hidden className="size-3" />
                                    {turn.outcome === 'answered'
                                        ? 'Assistant'
                                        : 'Automatic reply'}
                                </p>
                            </div>
                        )}
                    </li>
                ))}
                <div ref={end} />
            </ol>
            <footer className="grid gap-3 border-t p-3">
                {thread.status === 'waiting' && (
                    <div className="flex items-start gap-3 rounded-xl bg-amber-50 p-3 text-amber-950 dark:bg-amber-950 dark:text-amber-100">
                        <span className="rounded-lg bg-amber-200 p-2 dark:bg-amber-900">
                            <Phone aria-hidden className="size-4" />
                        </span>
                        <p className="min-w-0 text-xs">
                            <span className="block text-sm font-semibold">
                                Call or visit this guest
                            </span>
                            Replies are not sent from here. Mark the chat
                            resolved once you have helped.
                        </p>
                    </div>
                )}
                <div className="flex flex-wrap items-center gap-2">
                    {thread.reservationId !== null && (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={reservation({
                                    property,
                                    reservation: thread.reservationId,
                                })}
                            >
                                <ExternalLink aria-hidden /> Reservation
                            </Link>
                        </Button>
                    )}
                    {thread.stayId !== null &&
                        can('guest-requests.manage') &&
                        can('reservations.view') && (
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={requests(property, {
                                        query: { new: thread.stayId },
                                    })}
                                >
                                    <ClipboardPlus aria-hidden /> Log request
                                </Link>
                            </Button>
                        )}
                    <div className="ml-auto flex flex-wrap justify-end gap-2">
                        {thread.status !== 'closed' && (
                            <ConfirmButton
                                variant="destructive"
                                size="sm"
                                disabled={pending}
                                title="Close this chat?"
                                description="Contact the guest first if they need help. Their next message starts a new chat, and the assistant forgets this one."
                                confirmLabel="Close chat"
                                onConfirm={() => void change(close)}
                            >
                                <X aria-hidden /> Close chat
                            </ConfirmButton>
                        )}
                        {thread.status === 'waiting' && (
                            <Button
                                size="sm"
                                disabled={pending}
                                onClick={() => void change(resolve)}
                            >
                                <CheckCheck aria-hidden /> Mark resolved
                            </Button>
                        )}
                    </div>
                </div>
            </footer>
        </div>
    );
}
