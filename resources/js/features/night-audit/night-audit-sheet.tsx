import { http, router } from '@inertiajs/react';
import { Moon } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { AuditStatus } from '@/features/night-audit/audit-status';
import {
    AuditCompleted,
    AuditNotEnded,
    readiness,
} from '@/features/night-audit/audit-outcome';
import { EventIssues } from '@/features/night-audit/event-issues';
import { Readiness } from '@/features/night-audit/readiness';
import { RunAudit } from '@/features/night-audit/run-audit';
import { RunProgress } from '@/features/night-audit/run-progress';
import type { AuditPanel } from '@/features/night-audit/types';
import { show } from '@/routes/night-audit';

const POLL_INTERVAL = 1000;

/** The date after `value`, both as `yyyy-MM-dd`. */
const nextDay = (value: string) =>
    new Date(Date.parse(value) + 86_400_000).toISOString().slice(0, 10);

/** Follows estatell: fix what blocks, run, then watch the steps. The server decides what is allowed. */
export function NightAuditSheet({
    code,
    open,
    onClose,
}: {
    code: string;
    open: boolean;
    onClose: () => void;
}) {
    const [panel, setPanel] = useState<AuditPanel>();
    const [failed, setFailed] = useState(false);
    // The date this browser asked to run. It stays "running" until the queue has picked it up and finished.
    const [ran, setRan] = useState<{ date: string; attempt?: number }>();
    const [forcing, setForcing] = useState(false);

    const refresh = useCallback(() => {
        http.getClient()
            .request({
                ...show(code),
                headers: { Accept: 'application/json' },
            })
            .then((response) => {
                setPanel(JSON.parse(response.data) as AuditPanel);
                setFailed(false);
            })
            .catch(() => setFailed(true));
    }, [code]);

    const done = ran && panel?.previous_result?.business_date === ran.date;
    // A resume shows the old failure until the worker takes the next attempt.
    const failedAgain =
        panel?.audit?.status === 'failed' &&
        panel.audit.attempt !== ran?.attempt;
    const running =
        !done &&
        (panel?.status === 'running' || (ran !== undefined && !failedAgain));
    const day = panel?.business_date;

    useEffect(() => {
        if (open) refresh();
    }, [open, refresh]);

    useEffect(() => {
        if (!open || !running) return;
        const timer = window.setInterval(refresh, POLL_INTERVAL);
        return () => window.clearInterval(timer);
    }, [open, running, refresh]);

    // The header and sidebar show the business date. Fetch the new one once the run has finished.
    useEffect(() => {
        if (done) router.reload({ only: ['businessDate'] });
    }, [done]);

    const close = () => {
        setRan(undefined);
        setForcing(false);
        onClose();
    };

    const notEnded = panel?.status === 'not_ended';
    const stopped = !running && !done && panel?.can_resume;
    const previous = panel?.previous_result;
    const closing = ran?.date ?? day?.date;

    return (
        <Sheet open={open} onOpenChange={(next) => !next && close()}>
            <SheetContent className="w-full gap-0 sm:max-w-xl">
                <SheetHeader className="flex-row items-center gap-3 border-b px-5 py-4 pr-12">
                    <span
                        aria-hidden
                        className="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Moon className="size-5" />
                    </span>
                    <div>
                        <SheetTitle className="text-lg tracking-tight">
                            Night audit
                        </SheetTitle>
                        <SheetDescription>
                            {closing ? (
                                <>
                                    Close <DateText value={closing} />, open{' '}
                                    <DateText value={nextDay(closing)} />
                                </>
                            ) : (
                                'Close the business date and open the next one.'
                            )}
                        </SheetDescription>
                    </div>
                </SheetHeader>

                <div className="grid min-h-0 flex-1 content-start gap-6 overflow-y-auto p-5 text-sm">
                    {failed && (
                        <div role="alert" className="grid gap-2">
                            <p className="text-destructive">
                                The night audit could not be loaded.
                            </p>
                            <Button
                                variant="outline"
                                size="sm"
                                className="justify-self-start"
                                onClick={refresh}
                            >
                                Try again
                            </Button>
                        </div>
                    )}
                    {!panel && !failed && (
                        <Spinner className="mx-auto size-6" />
                    )}

                    {panel && !day && (
                        <p className="text-muted-foreground">
                            This property has no business date yet. Go live
                            first.
                        </p>
                    )}

                    {done || running ? (
                        // One element for both, so the ticking carries on when the server finishes.
                        <RunProgress run={done ? previous : panel?.audit} live>
                            {done && previous && (
                                <AuditCompleted
                                    code={code}
                                    run={previous}
                                    date={day?.date}
                                    onReview={() => setRan(undefined)}
                                />
                            )}
                        </RunProgress>
                    ) : (
                        panel &&
                        day && (
                            <>
                                {notEnded && (
                                    <AuditNotEnded
                                        date={day.date}
                                        closesAt={panel.next_scheduled_close}
                                        previous={previous}
                                    />
                                )}
                                {stopped && panel.audit && (
                                    <RunProgress run={panel.audit} />
                                )}
                                {!notEnded && !stopped && (
                                    <AuditStatus
                                        tone={readiness(panel).tone}
                                        icon={readiness(panel).icon}
                                        title={readiness(panel).title}
                                    >
                                        {readiness(panel).text}
                                    </AuditStatus>
                                )}
                                <Readiness
                                    panel={panel}
                                    editable={day.status === 'open'}
                                    onChanged={refresh}
                                />
                                <EventIssues
                                    events={panel.events}
                                    onChanged={refresh}
                                />
                                {panel.status === 'blocked' &&
                                    (panel.can_force ? (
                                        <Button
                                            variant="link"
                                            className="justify-self-start px-0"
                                            onClick={() => setForcing(!forcing)}
                                        >
                                            {forcing
                                                ? 'Do not force'
                                                : 'Force close…'}
                                        </Button>
                                    ) : (
                                        <p className="text-muted-foreground">
                                            Ask a manager to fix these or to
                                            force close.
                                        </p>
                                    ))}
                            </>
                        )
                    )}
                </div>

                <SheetFooter className="border-t bg-muted/30 px-5 py-4">
                    {panel && day && !done && !running && !notEnded ? (
                        <RunAudit
                            key={`${day.id}:${panel.audit?.attempt}:${forcing}`}
                            code={code}
                            panel={panel}
                            force={forcing && panel.can_force}
                            onAccepted={() => {
                                setRan({
                                    date: day.date,
                                    attempt: panel.audit?.attempt,
                                });
                                refresh();
                            }}
                        />
                    ) : (
                        <Button
                            variant="outline"
                            className="self-end"
                            onClick={close}
                        >
                            {done ? 'Done' : 'Close'}
                        </Button>
                    )}
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
