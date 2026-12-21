import { ReadinessGroup } from '@/features/night-audit/readiness-group';
import type { AuditPanel } from '@/features/night-audit/types';
import { cn } from '@/lib/utils';

/** One list per kind of problem, blockers first. What the audit does about it is said once, above the list. */
export function Readiness({
    panel,
    editable,
    onChanged,
}: {
    panel: AuditPanel;
    editable: boolean;
    onChanged: () => void;
}) {
    const sections = Object.values(
        Object.groupBy(panel.groups, (group) => group.label),
    ).filter((groups) => groups !== undefined);

    return sections
        .sort((a, b) => a[0].severity.localeCompare(b[0].severity))
        .map((groups) => {
            const { label, severity, advice } = groups[0];
            const blocker = severity === 'blocker';

            return (
                <section key={label} className="grid gap-2">
                    <h3 className="flex items-center gap-2 font-semibold">
                        <span
                            aria-hidden
                            className={cn(
                                'size-2 rounded-full',
                                blocker ? 'bg-destructive' : 'bg-amber-500',
                            )}
                        />
                        {label}
                        <span className="rounded-full bg-muted px-2 text-xs tabular-nums">
                            {groups.length}
                        </span>
                        {blocker && (
                            <span className="text-xs font-medium text-destructive">
                                Fix before running
                            </span>
                        )}
                    </h3>
                    {advice && (
                        <p className="text-xs text-muted-foreground">
                            {advice}
                        </p>
                    )}
                    <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                        {groups.map((group) => (
                            <ReadinessGroup
                                key={group.reservation_id}
                                group={group}
                                panel={panel}
                                editable={editable}
                                onChanged={onChanged}
                            />
                        ))}
                    </ul>
                </section>
            );
        });
}
