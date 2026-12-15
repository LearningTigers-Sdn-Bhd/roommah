import { router, usePage } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { AuditAction } from '@/features/night-audit/audit-action';
import type { AuditPanel } from '@/features/night-audit/types';
import { run } from '@/routes/night-audit';
export function AuditControls({ panel }: { panel: AuditPanel }) {
    const { currentProperty, supportAccess } = usePage().props;
    const [queued, setQueued] = useState(false);
    const { business_date: day, audit, status } = panel;
    const waiting = queued || status === 'running';
    useEffect(() => {
        if (!waiting) return;
        const poll = router.poll(2500, { only: ['panel', 'businessDate'] });
        return () => poll.stop();
    }, [waiting]);
    const label = panel.can_resume
        ? 'Resume audit'
        : panel.can_force
          ? 'Force audit'
          : 'Run audit';
    return (
        <section className="grid gap-3 rounded-xl border bg-card p-5 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">
                    {day ? <DateText value={day.date} /> : 'No open date'} ·{' '}
                    <StatusBadge
                        tone={
                            panel.can_run
                                ? 'success'
                                : panel.can_resume || panel.blocker_count
                                  ? 'danger'
                                  : 'neutral'
                        }
                    >
                        {queued ? 'Queued' : status.replaceAll('_', ' ')}
                    </StatusBadge>
                </h2>
                <div className="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.reload()}
                    >
                        Refresh
                    </Button>
                    {day &&
                        !supportAccess &&
                        !waiting &&
                        (panel.can_run ||
                            panel.can_force ||
                            panel.can_resume) && (
                            <AuditAction
                                title={label}
                                description={
                                    'Close ' +
                                    day.date +
                                    ' and post charges? ' +
                                    (panel.can_force
                                        ? 'This overrides readiness blockers.'
                                        : panel.can_resume
                                          ? 'Continue from the interrupted step.'
                                          : 'This opens the next business date.')
                                }
                                route={run(currentProperty!.code)}
                                fields={{
                                    business_date_id: day.id,
                                    ...(panel.can_resume && audit
                                        ? { resume_attempt: audit.attempt }
                                        : panel.can_force
                                          ? { force: true }
                                          : {}),
                                }}
                                reasonLimit={panel.can_force ? 500 : undefined}
                                onAccepted={() => setQueued(true)}
                            />
                        )}
                </div>
            </div>
            <p role="status">
                {panel.blocker_count} blocking · {panel.warning_count} warnings
            </p>
            <p className="text-muted-foreground">
                Property time <DateText value={panel.local_time} /> ·{' '}
                {panel.next_scheduled_close ? (
                    <>
                        Scheduled{' '}
                        <DateText value={panel.next_scheduled_close} />
                    </>
                ) : (
                    'Manual close'
                )}
            </p>
            {status === 'not_ended' && (
                <p>Wait until midnight at the property, then refresh.</p>
            )}
            {!day && <p>Open a business date before running night audit.</p>}
            {queued && (
                <p role="status">
                    Waiting for the worker. If the run does not start, check the
                    queue before reloading this page.
                </p>
            )}
        </section>
    );
}
