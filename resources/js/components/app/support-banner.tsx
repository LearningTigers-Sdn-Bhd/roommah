import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { end } from '@/routes/support/access';

const REMIND_AFTER_MINUTES = 30;

/** A support session has no time limit. After a while the banner asks the user to end it. */
export function SupportBanner({
    reason,
    startedAt,
}: {
    reason?: string;
    startedAt?: string;
}) {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now()), 30_000);

        return () => clearInterval(timer);
    }, []);

    const minutes = startedAt
        ? Math.max(0, Math.floor((now - Date.parse(startedAt)) / 60_000))
        : 0;
    const overdue = minutes >= REMIND_AFTER_MINUTES;

    return (
        <div
            role="status"
            className={
                'flex flex-wrap items-center justify-between gap-3 border-b px-5 py-2.5 text-sm ' +
                (overdue
                    ? 'border-destructive bg-destructive/10 text-destructive'
                    : 'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100')
            }
        >
            <span>
                <strong>Support view active</strong>
                {reason ? ` · Reason: ${reason.replaceAll('_', ' ')}` : ''}
                {` · ${minutes} min`}
                {overdue
                    ? ' · Still needed? End the session when you are done.'
                    : ''}
            </span>
            <Button
                size="sm"
                variant="outline"
                onClick={() => router.post(end.url())}
            >
                End support access
            </Button>
        </div>
    );
}
