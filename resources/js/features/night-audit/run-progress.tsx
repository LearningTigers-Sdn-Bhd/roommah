import { Check, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Spinner } from '@/components/ui/spinner';
import type { AuditRun } from '@/features/night-audit/types';
import { cn } from '@/lib/utils';

const STEPS = [
    'claim_business_date',
    'resolve_missed_arrivals',
    'resolve_overdue_departures',
    'post_room_charges',
    'post_scheduled_add_ons',
    'post_facility_charges',
    'update_room_statuses',
    'snapshot_statistics',
    'close_and_open_next',
];
const TICK = 450;

const label = (step: string) =>
    step.charAt(0).toUpperCase() + step.slice(1).replaceAll('_', ' ');

/** A fast worker finishes in one poll. Tick the finished steps one at a time so the run can be followed. */
function usePaced(target: number, live: boolean) {
    const [still] = useState(
        () =>
            !live ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    );
    const [count, setCount] = useState(0);

    useEffect(() => {
        if (still || count >= target) return;
        const timer = window.setTimeout(() => setCount(count + 1), TICK);
        return () => window.clearTimeout(timer);
    }, [still, count, target]);

    return still ? target : Math.min(count, target);
}

function Ring({ part, state }: { part: number; state: string }) {
    const length = 2 * Math.PI * 42;

    return (
        <div
            role="progressbar"
            aria-label="Audit progress"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(part * 100)}
            className={cn(
                'relative grid size-28 place-items-center',
                state === 'done'
                    ? 'text-emerald-600 dark:text-emerald-400'
                    : state === 'failed'
                      ? 'text-destructive'
                      : 'text-primary',
            )}
        >
            <svg viewBox="0 0 96 96" className="absolute inset-0 -rotate-90">
                <circle
                    cx="48"
                    cy="48"
                    r="42"
                    fill="none"
                    strokeWidth="7"
                    className="stroke-muted"
                />
                <circle
                    cx="48"
                    cy="48"
                    r="42"
                    fill="none"
                    strokeWidth="7"
                    strokeLinecap="round"
                    stroke="currentColor"
                    strokeDasharray={length}
                    strokeDashoffset={length * (1 - part)}
                    className="transition-[stroke-dashoffset] duration-500 motion-reduce:transition-none"
                />
            </svg>
            {state === 'done' ? (
                <Check className="size-12 animate-in zoom-in-50 motion-reduce:animate-none" />
            ) : (
                <span className="text-2xl font-semibold text-foreground tabular-nums">
                    {Math.round(part * 100)}%
                </span>
            )}
        </div>
    );
}

/** The run as a ring and a list of steps. `children` appear once the last step is ticked. */
export function RunProgress({
    run,
    live = false,
    children,
}: {
    run?: AuditRun | null;
    live?: boolean;
    children?: ReactNode;
}) {
    const steps =
        run?.steps ??
        STEPS.map((step) => ({
            step,
            status: null,
            processed_count: 0,
            failed_count: 0,
        }));
    const completed = steps.filter(
        (step) => step.status === 'completed',
    ).length;
    const shown = usePaced(completed, live);
    const finished = shown === steps.length;
    const failed = shown === completed && steps[shown]?.status === 'failed';
    const state = finished ? 'done' : failed ? 'failed' : 'running';

    return (
        <div className="grid gap-5">
            <div className="grid justify-items-center gap-3 pt-2 text-center">
                <Ring part={shown / steps.length} state={state} />
                <div role="status">
                    <p className="text-lg font-semibold">
                        {finished
                            ? 'Night audit completed'
                            : failed
                              ? 'The audit stopped before it finished'
                              : run
                                ? label(steps[shown].step)
                                : 'Starting the audit…'}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {finished
                            ? 'Every step is done.'
                            : failed
                              ? 'Finished steps are kept and will not post again.'
                              : `Step ${shown + 1} of ${steps.length}. You can close this; the audit keeps running.`}
                    </p>
                </div>
            </div>
            {finished && children}
            <ol className="rounded-xl border bg-card p-2">
                {steps.map((step, index) => {
                    const ticked = index < shown;
                    const broken = failed && index === shown;
                    const current = !finished && !failed && index === shown;

                    return (
                        <li
                            key={step.step}
                            aria-current={current ? 'step' : undefined}
                            className={cn(
                                'relative flex items-center gap-3 rounded-lg px-2 py-2.5 transition-colors',
                                current && 'bg-primary/10 font-medium',
                            )}
                        >
                            {index < steps.length - 1 && (
                                // The line to the next step fills once that step is ticked.
                                <span
                                    aria-hidden
                                    className="absolute top-[calc(50%+0.75rem)] left-[17px] h-[calc(100%-1.5rem)] w-0.5 overflow-hidden rounded-full bg-border"
                                >
                                    <span
                                        className={cn(
                                            'block size-full origin-top bg-emerald-600 transition-transform duration-300 motion-reduce:transition-none',
                                            index + 1 >= shown && 'scale-y-0',
                                        )}
                                    />
                                </span>
                            )}
                            <span
                                aria-hidden
                                className={cn(
                                    'grid size-5 shrink-0 place-items-center rounded-full border',
                                    ticked &&
                                        'border-emerald-600 bg-emerald-600 text-white',
                                    current && 'border-transparent',
                                    broken &&
                                        'border-destructive bg-destructive text-white',
                                )}
                            >
                                {ticked && (
                                    <Check className="size-3 animate-in zoom-in-50 motion-reduce:animate-none" />
                                )}
                                {current && (
                                    <Spinner className="size-4 text-primary" />
                                )}
                                {broken && <X className="size-3" />}
                            </span>
                            <span
                                className={cn(
                                    'mr-auto',
                                    !ticked &&
                                        !current &&
                                        !broken &&
                                        'text-muted-foreground',
                                )}
                            >
                                {label(step.step)}
                                <span className="sr-only">
                                    {ticked ? ', done' : ''}
                                </span>
                            </span>
                            {ticked && step.failed_count > 0 ? (
                                <span className="rounded-full bg-amber-100 px-2 text-xs font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-300">
                                    {step.failed_count} left for you
                                </span>
                            ) : (
                                ticked &&
                                step.step.startsWith('post_') &&
                                step.processed_count > 0 && (
                                    <span className="rounded-full bg-muted px-2 text-xs tabular-nums">
                                        {step.processed_count} posted
                                    </span>
                                )
                            )}
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
