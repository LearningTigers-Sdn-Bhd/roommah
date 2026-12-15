import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PropertyMoney } from '@/components/app/property-money';
import { StatusBadge } from '@/components/app/status-badge';
import { UnitActionPreviewDialog } from '@/components/app/unit-action-preview-dialog';
import { Button } from '@/components/ui/button';
import { AuditAction } from '@/features/night-audit/audit-action';
import type { AuditPanel, Issue } from '@/features/night-audit/types';
import { fix } from '@/routes/night-audit';
import { retry, dismiss } from '@/routes/night-audit/exceptions';
import { show, folio, checkOut } from '@/routes/reservations';
function Entry({
    entry,
    reservation,
    editable,
}: {
    entry: Issue;
    reservation: number;
    editable: boolean;
}) {
    const [preview, setPreview] = useState(false);
    const property = usePage().props.currentProperty!.code;
    const args = { property, reservation };
    const unit = entry.reservation_unit_id;
    const exception = entry.exception_id;
    return (
        <li className="grid gap-2 py-3">
            <p>
                <strong>{entry.label}</strong> ·{' '}
                {entry.amount === null ? (
                    entry.detail
                ) : (
                    <PropertyMoney amount={entry.amount} />
                )}{' '}
                {entry.audit_date && <DateText value={entry.audit_date} />}
            </p>
            {entry.no_show_fee !== null && (
                <p>
                    No-show fee: <PropertyMoney amount={entry.no_show_fee} />
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                {entry.allowed_actions.map((action) => {
                    if (
                        action === 'open_reservation' ||
                        action === 'open_folio' ||
                        action === 'check-out'
                    )
                        return (
                            <Button
                                key={action}
                                size="sm"
                                variant="outline"
                                asChild
                            >
                                <Link
                                    href={
                                        action === 'open_folio'
                                            ? folio(args, {
                                                  query: {
                                                      folio: entry.folio_id,
                                                  },
                                              })
                                            : action === 'check-out'
                                              ? checkOut(args)
                                              : show(args)
                                    }
                                >
                                    {action === 'open_folio'
                                        ? 'Open folio'
                                        : action === 'check-out'
                                          ? 'Check out'
                                          : 'Open reservation'}
                                </Link>
                            </Button>
                        );
                    if (!editable) return null;
                    if (action === 'check-in' && unit)
                        return (
                            <Button
                                key={action}
                                size="sm"
                                onClick={() => setPreview(true)}
                            >
                                Check in
                            </Button>
                        );
                    if (exception && ['retry', 'dismiss'].includes(action))
                        return action === 'retry' ? (
                            <AuditAction
                                key={action}
                                title="Retry charge"
                                description={
                                    'Post the missed room charge for ' +
                                    entry.label +
                                    ' on the open date?'
                                }
                                route={retry({ property, exception })}
                            />
                        ) : (
                            <AuditAction
                                key={action}
                                title="Dismiss exception"
                                description={
                                    'Resolve ' +
                                    entry.label +
                                    ' without posting a charge?'
                                }
                                reasonLimit={1000}
                                route={dismiss({ property, exception })}
                            />
                        );
                    const label =
                        action === 'assign'
                            ? 'Assign room or bed'
                            : action === 'extend'
                              ? 'Extend one night'
                              : 'Mark no-show';
                    return unit &&
                        ['assign', 'extend', 'no-show'].includes(action) ? (
                        <AuditAction
                            key={action}
                            title={label}
                            description={
                                label +
                                ' for ' +
                                entry.label +
                                '? This changes the stay and may incur charges.'
                            }
                            route={fix(args)}
                            fields={{ fix: action, unit_id: unit }}
                        />
                    ) : null;
                })}
            </div>
            {preview && unit && (
                <UnitActionPreviewDialog
                    property={property}
                    reservationId={reservation}
                    unitId={unit}
                    reference={entry.label}
                    mode="check_in"
                    onClose={() => setPreview(false)}
                />
            )}
        </li>
    );
}
export function Readiness({
    groups,
    editable,
}: {
    groups: AuditPanel['groups'];
    editable: boolean;
}) {
    return (
        <section className="grid gap-3 text-sm">
            <h2 className="text-lg font-semibold">Readiness checks</h2>
            {!groups.length && (
                <EmptyState
                    title="No issues found"
                    description="Refresh before closing the day to check for recent changes."
                />
            )}
            {groups.map((group) => (
                <article
                    className="rounded-xl border bg-card p-4"
                    key={group.label + group.reservation_id}
                >
                    <h3 className="flex flex-wrap items-center gap-2 font-semibold">
                        <StatusBadge
                            tone={
                                group.severity === 'blocker'
                                    ? 'danger'
                                    : 'warning'
                            }
                        >
                            {group.severity}
                        </StatusBadge>
                        {group.label} · Reservation #{group.reservation_id}
                    </h3>
                    {group.advice && (
                        <p className="my-2 text-muted-foreground">
                            {group.advice}
                        </p>
                    )}
                    <ul className="divide-y">
                        {group.entries.map((item) => (
                            <Entry
                                key={
                                    item.label +
                                    ':' +
                                    item.exception_id +
                                    ':' +
                                    item.reservation_unit_id
                                }
                                entry={item}
                                reservation={group.reservation_id}
                                editable={editable}
                            />
                        ))}
                    </ul>
                </article>
            ))}
        </section>
    );
}
