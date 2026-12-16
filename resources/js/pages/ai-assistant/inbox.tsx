import { Head, usePage, router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { History, type Turn } from '@/features/self-check-in/chat';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { show, resolve } from '@/routes/ai-assistant/inbox';
type Thread = {
    id: string;
    place: string;
    waitingForStaff: boolean;
    escalatedAt: string;
};
export default function Inbox({ threads }: { threads: Thread[] }) {
    const {
        url,
        props: { currentProperty, supportAccess },
    } = usePage();
    const [detail, setDetail] = useState<{ thread: Thread; turns: Turn[] }>();
    const { pending, message, send } = useGuestRequest();
    const code = currentProperty?.code;
    const requested = new URLSearchParams(url.split('?')[1]).get('thread');
    const linkedThread = threads.find((thread) => thread.id === requested)?.id;
    const openThread = useCallback(
        async (id: string) => {
            if (!code) return;
            const result = await send<{ thread: Thread; turns: Turn[] }>(
                show([code, id]),
            );
            if (result) setDetail(result);
        },
        [code, send],
    );
    useEffect(() => {
        if (linkedThread) void openThread(linkedThread);
    }, [linkedThread, openThread]);
    if (!code) return null;
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Guest chats" />
            <PageHeader
                title="Guest chats"
                description="Review conversations referred to the front desk."
            />
            <p role="status">{pending ? 'Working…' : message}</p>
            <div className="grid gap-4 lg:grid-cols-[20rem_1fr]">
                <div className="grid content-start gap-2">
                    {!threads.length && 'No conversations yet.'}
                    {threads.map((t) => (
                        <Button
                            className="h-auto justify-start whitespace-normal"
                            variant={
                                detail?.thread.id === t.id
                                    ? 'default'
                                    : 'outline'
                            }
                            key={t.id}
                            disabled={pending}
                            onClick={() => void openThread(t.id)}
                        >
                            {t.place} · <DateText value={t.escalatedAt} /> ·{' '}
                            {t.waitingForStaff ? 'Waiting' : 'Resolved'}
                        </Button>
                    ))}
                </div>
                {detail && (
                    <Card className="min-w-0 p-5">
                        <History turns={detail.turns} />
                        {detail.thread.waitingForStaff && !supportAccess && (
                            <Button
                                disabled={pending}
                                onClick={async () => {
                                    if (
                                        window.confirm(
                                            'Mark this conversation resolved?',
                                        ) &&
                                        (await send(
                                            resolve([code, detail.thread.id]),
                                        ))
                                    ) {
                                        setDetail(undefined);
                                        router.reload();
                                    }
                                }}
                            >
                                Resolve conversation
                            </Button>
                        )}
                    </Card>
                )}
            </div>
        </div>
    );
}
