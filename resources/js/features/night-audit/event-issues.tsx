import { Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { AuditAction } from '@/features/night-audit/audit-action';
import type { AuditPanel } from '@/features/night-audit/types';
import { bookings } from '@/routes/events';
import { dismiss } from '@/routes/night-audit/exceptions';

/** Event bookings an earlier audit could not charge. */
export function EventIssues({
    events,
    onChanged,
}: {
    events: AuditPanel['events'];
    onChanged: () => void;
}) {
    const property = usePage().props.currentProperty!.code;
    if (!events.length) return null;

    return (
        <section className="grid gap-3">
            <h3 className="font-medium">Event charges not posted</h3>
            {events.map((item) => (
                <article
                    key={item.exception_id}
                    className="grid gap-3 rounded-lg border p-4"
                >
                    <div>
                        <h4 className="font-medium">{item.event}</h4>
                        <p className="text-muted-foreground">{item.detail}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button size="sm" variant="outline" asChild>
                            <Link
                                href={bookings({
                                    property,
                                    event: item.event_id,
                                })}
                            >
                                Open event
                            </Link>
                        </Button>
                        <AuditAction
                            title="Dismiss exception"
                            description={`Resolve ${item.event} without posting a charge?`}
                            reasonLimit={1000}
                            route={dismiss({
                                property,
                                exception: item.exception_id,
                            })}
                            onDone={onChanged}
                        />
                    </div>
                </article>
            ))}
        </section>
    );
}
