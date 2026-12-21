import {
    CircleCheck,
    Clock,
    FileText,
    OctagonAlert,
    TriangleAlert,
} from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import { AuditStatus } from '@/features/night-audit/audit-status';
import type { AuditPanel, AuditRun } from '@/features/night-audit/types';
import { usePermissions } from '@/hooks/use-permissions';
import { nightAuditPacket } from '@/routes/reports';

export function readiness({
    status,
    blocker_count,
    warning_count,
    events,
}: AuditPanel) {
    const looks = warning_count + events.length;
    if (blocker_count)
        return {
            tone: status === 'blocked' ? 'danger' : 'neutral',
            icon: OctagonAlert,
            title: `${blocker_count} to fix before the audit can run`,
            text: 'Open each item below and fix it.',
        } as const;
    if (looks)
        return {
            tone: 'warning',
            icon: TriangleAlert,
            title: `Ready to run, ${looks} to look at`,
            text: 'You can run now. What you leave is handled as each list says.',
        } as const;

    return {
        tone: 'success',
        icon: CircleCheck,
        title: 'Ready to run',
        text: 'Nothing needs you.',
    } as const;
}

/** What to do after a run: read the packet, or go through what the audit left. */
export function AuditCompleted({
    code,
    run,
    date,
    onReview,
}: {
    code: string;
    run: AuditRun;
    date?: string;
    onReview: () => void;
}) {
    const { can } = usePermissions();
    const open = run.exceptions.filter((item) => !item.resolved_at).length;

    return (
        <div className="grid animate-in gap-3 duration-500 fade-in slide-in-from-bottom-2 motion-reduce:animate-none">
            <AuditStatus
                tone={open ? 'warning' : 'success'}
                icon={open ? TriangleAlert : CircleCheck}
                title={
                    date ? (
                        <>
                            Now trading on <DateText value={date} />
                        </>
                    ) : (
                        'The business date is closed'
                    )
                }
            >
                {open
                    ? `Items that still need a look: ${open}.`
                    : 'Nothing was left for you.'}
            </AuditStatus>
            <div className="flex flex-wrap justify-center gap-2">
                {open > 0 && (
                    <Button variant="outline" onClick={onReview}>
                        Review items
                    </Button>
                )}
                {can('reports.view') && (
                    <Button variant="outline" asChild>
                        <a
                            href={
                                nightAuditPacket({
                                    property: code,
                                    date: run.business_date,
                                }).url
                            }
                            target="_blank"
                            rel="noreferrer"
                        >
                            <FileText />
                            Open packet
                        </a>
                    </Button>
                )}
            </div>
        </div>
    );
}

export function AuditNotEnded({
    date,
    closesAt,
    previous,
}: {
    date: string;
    closesAt: string | null;
    previous?: AuditRun | null;
}) {
    return (
        <AuditStatus
            tone="neutral"
            icon={Clock}
            title={
                <>
                    <DateText value={date} /> has not ended
                </>
            }
        >
            <p>
                {closesAt ? (
                    <>
                        It closes automatically at <DateText value={closesAt} />
                        .
                    </>
                ) : (
                    'Automatic audit is off. Run it after midnight.'
                )}
            </p>
            {previous?.completed_at && (
                <p>
                    Last closed <DateText value={previous.business_date} /> at{' '}
                    <DateText value={previous.completed_at} />
                    {previous.trigger === 'scheduled'
                        ? ', automatically.'
                        : previous.actor_name
                          ? ` by ${previous.actor_name}.`
                          : '.'}
                </p>
            )}
        </AuditStatus>
    );
}
