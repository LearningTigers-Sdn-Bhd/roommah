import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import type { AuditRun } from '@/features/night-audit/types';
export function RunSummary({ run }: { run: AuditRun }) {
    const completed = run.steps.filter(
        (step) => step.status === 'completed',
    ).length;
    return (
        <section className="grid gap-3 rounded-xl border bg-card p-4 text-sm">
            <h2 className="text-lg font-semibold">
                Audit #{run.id} · <DateText value={run.business_date} />{' '}
                <StatusBadge
                    tone={
                        run.status === 'completed'
                            ? 'success'
                            : run.status === 'failed'
                              ? 'danger'
                              : 'neutral'
                    }
                >
                    {run.status}
                </StatusBadge>
            </h2>
            <p>
                {run.trigger} · {run.actor_name} · Attempt {run.attempt} ·
                Started <DateText value={run.started_at} />
                {run.completed_at && (
                    <>
                        {' '}
                        · Finished <DateText value={run.completed_at} />
                    </>
                )}
            </p>
            {run.force_reason && <p>Forced: {run.force_reason}</p>}
            <p role="status">
                {completed} of {run.steps.length} steps complete ·{' '}
                {run.exceptions.length} exceptions
            </p>
            <progress
                className="h-2 w-full"
                aria-label="Audit progress"
                max={run.steps.length}
                value={completed}
            />
            <ol className="divide-y">
                {run.steps.map((step) => (
                    <li
                        className="flex flex-wrap items-center gap-2 py-2"
                        key={step.step}
                    >
                        <span className="mr-auto capitalize">
                            {step.step.replaceAll('_', ' ')}
                        </span>
                        {step.processed_count} processed · {step.failed_count}{' '}
                        failed{' '}
                        <StatusBadge
                            tone={
                                step.status === 'failed'
                                    ? 'danger'
                                    : step.status === 'completed'
                                      ? 'success'
                                      : 'neutral'
                            }
                        >
                            {step.status ?? 'Waiting'}
                        </StatusBadge>
                        {step.message && (
                            <p className="w-full">{step.message}</p>
                        )}
                    </li>
                ))}
            </ol>
            {run.exceptions.map((item) => (
                <p key={item.id} className="rounded-md bg-muted p-3">
                    #{item.id} · {item.type.replaceAll('_', ' ')} ·{' '}
                    {item.message}{' '}
                    {item.resolved_at && (
                        <>
                            Resolved <DateText value={item.resolved_at} /> ·{' '}
                            {item.resolution_reason}
                        </>
                    )}
                </p>
            ))}
        </section>
    );
}
