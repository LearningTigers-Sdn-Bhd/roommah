import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, ChevronRight } from 'lucide-react';
import { Hint } from '@/components/app/hint';
import { useState } from 'react';
import { PropertyMoney } from '@/components/app/property-money';
import { Button } from '@/components/ui/button';
import { AuditAction } from '@/features/night-audit/audit-action';
import { CheckInAllDialog } from '@/features/night-audit/check-in-all-dialog';
import { ReadinessEntry } from '@/features/night-audit/readiness-entry';
import type { AuditPanel } from '@/features/night-audit/types';
import { mainAction, otherAction } from '@/features/night-audit/row-action';
import { cn } from '@/lib/utils';
import { fix } from '@/routes/night-audit';
import { checkOut, show } from '@/routes/reservations';

const allLabels = {
    assign: 'Assign rooms',
    extend: 'Extend all 1 night',
    'no-show': 'All no-show',
} as const;

/** One booking's row. A group booking acts on all its units or opens to each one. */
export function ReadinessGroup({
    group,
    panel,
    editable,
    onChanged,
}: {
    group: AuditPanel['groups'][number];
    panel: AuditPanel;
    editable: boolean;
    onChanged: () => void;
}) {
    const property = usePage().props.currentProperty!.code;
    const args = { property, reservation: group.reservation_id };
    const booking = panel.bookings[group.reservation_id];
    const many = group.entries.length > 1;
    const [open, setOpen] = useState(false);
    const can = (action: string) =>
        group.entries.filter((entry) => entry.allowed_actions.includes(action))
            .length > 1;

    const name = booking?.guest ?? booking?.reference ?? group.label;

    if (!many)
        return (
            <ReadinessEntry
                entry={group.entries[0]}
                reservation={group.reservation_id}
                title={name}
                reference={booking?.reference}
                editable={editable}
                onChanged={onChanged}
            />
        );

    return (
        <li>
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2.5">
                <Button
                    variant="ghost"
                    className="h-auto min-w-44 flex-1 justify-start px-0 text-left hover:bg-transparent"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                >
                    <ChevronRight
                        className={cn(
                            'transition-transform motion-reduce:transition-none',
                            open && 'rotate-90',
                        )}
                    />
                    <span>
                        <span className="block font-medium">{name}</span>
                        <span className="block text-xs font-normal text-muted-foreground">
                            {booking?.reference} · {group.entries.length} items
                        </span>
                    </span>
                </Button>
                <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
                    {editable && can('check-in') && (
                        <CheckInAllDialog
                            methods={panel.payment_methods}
                            property={property}
                            reservation={group.reservation_id}
                            onDone={onChanged}
                        />
                    )}
                    {can('check-out') && (
                        <Button size="sm" className={mainAction} asChild>
                            <Link href={checkOut(args)}>Check out all</Link>
                        </Button>
                    )}
                    {(['assign', 'extend', 'no-show'] as const).map(
                        (action) =>
                            editable &&
                            can(action) && (
                                <AuditAction
                                    key={action}
                                    className={otherAction}
                                    onDone={onChanged}
                                    title={allLabels[action]}
                                    description={
                                        action === 'no-show' &&
                                        group.entries.some(
                                            (entry) => entry.no_show_fee,
                                        ) ? (
                                            <>
                                                Mark all units as no-show? Fees:{' '}
                                                {group.entries.map((entry) => (
                                                    <span key={entry.label}>
                                                        {entry.label}{' '}
                                                        <PropertyMoney
                                                            amount={
                                                                entry.no_show_fee ??
                                                                '0.00'
                                                            }
                                                        />{' '}
                                                    </span>
                                                ))}
                                            </>
                                        ) : (
                                            `${allLabels[action]}? This changes the stays and may incur charges.`
                                        )
                                    }
                                    route={fix(args)}
                                    fields={{ fix: action }}
                                />
                            ),
                    )}
                    <Hint label="Open reservation">
                        <Button
                            size="icon"
                            variant="outline"
                            className="size-8"
                            asChild
                        >
                            <Link
                                aria-label={`Open reservation: ${name}`}
                                href={show(args)}
                            >
                                <ArrowUpRight />
                            </Link>
                        </Button>
                    </Hint>
                </div>
            </div>
            {open && (
                <ul className="divide-y border-t bg-muted/30 pl-6">
                    {group.entries.map((entry) => (
                        <ReadinessEntry
                            key={`${entry.label}:${entry.exception_id}:${entry.reservation_unit_id}`}
                            entry={entry}
                            reservation={group.reservation_id}
                            title={
                                (entry.reservation_unit_id &&
                                    panel.guests[entry.reservation_unit_id]) ||
                                name
                            }
                            editable={editable}
                            onChanged={onChanged}
                        />
                    ))}
                </ul>
            )}
        </li>
    );
}
