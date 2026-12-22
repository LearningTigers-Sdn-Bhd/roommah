import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { Inbox as InboxIcon, MessagesSquare } from 'lucide-react';
import { useState } from 'react';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EmptyState } from '@/components/app/empty-state';
import { EnumSelect } from '@/components/app/enum-select';
import { OfficeTabs } from '@/components/app/office-tabs';
import { PageHeader } from '@/components/app/page-header';
import { ChatConversation } from '@/features/guest-chats/chat-conversation';
import { ChatList } from '@/features/guest-chats/chat-list';
import { placeLabels, type ChatRow } from '@/features/guest-chats/types';
import { index } from '@/routes/ai-assistant/inbox';
import { cn } from '@/lib/utils';

export default function Inbox({
    view,
    place,
    range,
    threads,
    waitingCount,
}: {
    view: 'waiting' | 'all';
    place: string | null;
    range: { from: string; to: string } | null;
    threads: ChatRow[];
    waitingCount: number;
}) {
    const {
        url,
        props: { currentProperty, businessDate },
    } = usePage();
    // The handover notification links to one chat.
    const linked = new URLSearchParams(url.split('?')[1]).get('thread');
    const [selected, setSelected] = useState(linked ?? undefined);
    const [seen, setSeen] = useState(linked);
    if (linked !== seen) {
        setSeen(linked);
        if (linked) setSelected(linked);
    }
    // There is no push, so ask again for new handovers.
    usePoll(30_000, {
        only: ['threads', 'waitingCount', 'waitingChatsCount'],
    });
    if (!currentProperty) return null;
    const property = currentProperty.code;
    const row = threads.find(({ id }) => id === selected);
    const query = (next: {
        view?: string;
        place?: string;
        range?: { from: string; to: string | null } | null;
    }) => {
        const dates = next.range === undefined ? range : next.range;
        return index(property, {
            query: {
                view: (next.view ?? view) === 'all' ? 'all' : null,
                place:
                    (next.place ?? place ?? 'any') === 'any'
                        ? null
                        : (next.place ?? place),
                from: dates?.from ?? null,
                to: dates?.to ?? null,
            },
        });
    };

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-4 px-4 py-6 sm:p-8">
            <Head title="Guest chats" />
            <PageHeader
                title="Guest chats"
                description="Chats guests had with the hotel assistant. The ones asking for the front desk need you."
            />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <OfficeTabs
                    variant="segmented"
                    label="Chat views"
                    items={[
                        {
                            label: 'Needs reply',
                            icon: InboxIcon,
                            href: query({ view: 'waiting' }),
                            active: view === 'waiting',
                            count: waitingCount,
                            attention: true,
                        },
                        {
                            label: 'All chats',
                            icon: MessagesSquare,
                            href: query({ view: 'all' }),
                            active: view === 'all',
                        },
                    ]}
                />
                <div className="flex flex-wrap justify-end gap-2">
                    <DateRangePicker
                        label="Any date"
                        businessDate={businessDate ?? ''}
                        value={range}
                        onValueChange={(next) => {
                            // Wait for both ends before asking the server.
                            if (next && !next.to) return;
                            router.visit(query({ range: next }), {
                                preserveState: true,
                            });
                        }}
                    />
                    <EnumSelect
                        aria-label="Where the chat started"
                        className="w-44"
                        value={place ?? 'any'}
                        options={[
                            { value: 'any', label: 'All places' },
                            ...Object.entries(placeLabels).map(
                                ([value, label]) => ({ value, label }),
                            ),
                        ]}
                        onValueChange={(next) =>
                            router.visit(query({ place: next }), {
                                preserveState: true,
                            })
                        }
                    />
                </div>
            </div>
            {threads.length === 0 && !selected ? (
                <EmptyState
                    title={
                        place || range
                            ? 'No chats match these filters'
                            : view === 'waiting'
                              ? 'No guest is waiting'
                              : 'No chats yet'
                    }
                    description={
                        view === 'waiting'
                            ? 'A chat shows here when a guest asks for the front desk.'
                            : 'Guest chats with the hotel assistant show here.'
                    }
                />
            ) : (
                <div className="grid h-[calc(100dvh-18rem)] min-h-112 min-w-0 overflow-hidden rounded-2xl border bg-card lg:grid-cols-[22rem_minmax(0,1fr)]">
                    <div
                        className={cn(
                            'min-h-0 overflow-y-auto bg-muted/40 lg:border-r',
                            selected && 'max-lg:hidden',
                        )}
                    >
                        <ChatList
                            threads={threads}
                            selected={selected}
                            onSelect={setSelected}
                        />
                    </div>
                    <div
                        className={cn(
                            'flex min-h-0 min-w-0 flex-col',
                            !selected && 'max-lg:hidden',
                        )}
                    >
                        {selected ? (
                            <ChatConversation
                                property={property}
                                id={selected}
                                version={`${row?.lastAt}${row?.status}`}
                                onBack={() => setSelected(undefined)}
                            />
                        ) : (
                            <p className="m-auto p-8 text-sm text-muted-foreground">
                                Choose a chat to read it.
                            </p>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
