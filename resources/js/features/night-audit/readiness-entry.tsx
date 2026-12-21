import { Link, usePage } from '@inertiajs/react';
import type { UrlMethodPair } from '@inertiajs/core';
import { useState, type ReactNode } from 'react';
import {
    ArrowUpRight,
    CalendarPlus,
    DoorOpen,
    LogIn,
    LogOut,
    Receipt,
    RotateCcw,
    UserX,
    X,
} from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { UnitActionPreviewDialog } from '@/components/app/unit-action-preview-dialog';
import { AuditAction } from '@/features/night-audit/audit-action';
import { FixPriceDialog } from '@/features/night-audit/fix-price-dialog';
import { RowActions, type Choice } from '@/features/night-audit/row-actions';
import type { Issue } from '@/features/night-audit/types';
import { fix } from '@/routes/night-audit';
import { dismiss, retry } from '@/routes/night-audit/exceptions';
import { facilities, folio, show } from '@/routes/reservations';

const fixes = [
    { action: 'assign', label: 'Assign room', icon: DoorOpen },
    { action: 'extend', label: 'Extend 1 night', icon: CalendarPlus },
    { action: 'no-show', label: 'No-show', icon: UserX },
];

type Confirm = {
    title: string;
    description: ReactNode;
    route: UrlMethodPair;
    fields?: Record<string, string | number>;
    reasonLimit?: number;
};

/** One unit, folio or exception of a row, with the actions the server allows. */
export function ReadinessEntry({
    entry,
    reservation,
    title,
    reference,
    editable,
    onChanged,
}: {
    entry: Issue;
    reservation: number;
    title: string;
    reference?: string;
    editable: boolean;
    onChanged: () => void;
}) {
    const [preview, setPreview] = useState<'check_in' | 'check_out'>();
    const property = usePage().props.currentProperty!.code;
    const args = { property, reservation };
    const unit = entry.reservation_unit_id;
    const exception = entry.exception_id;
    const fee = entry.no_show_fee !== null && Number(entry.no_show_fee) > 0;
    const [confirm, setConfirm] = useState<Confirm>();
    const allows = (action: string) => entry.allowed_actions.includes(action);
    // The name opens the record, so no separate button is needed for that.
    const record = allows('open_reservation')
        ? entry.facility_booking_id
            ? facilities(args)
            : show(args)
        : null;
    const choices: Choice[] = [];

    if (editable && unit && allows('check-in'))
        choices.push({
            key: 'check-in',
            label: 'Check in',
            icon: LogIn,
            onSelect: () => setPreview('check_in'),
        });
    if (unit && allows('check-out'))
        choices.push({
            key: 'check-out',
            label: 'Check out',
            icon: LogOut,
            onSelect: () => setPreview('check_out'),
        });
    if (editable && exception && allows('retry'))
        choices.push({
            key: 'retry',
            label: 'Retry charge',
            icon: RotateCcw,
            onSelect: () =>
                setConfirm({
                    title: 'Retry charge',
                    description: `Post the missed room charge for ${entry.label} on the open date?`,
                    route: retry({ property, exception }),
                }),
        });
    for (const { action, label, icon } of fixes)
        if (editable && unit && allows(action))
            choices.push({
                key: action,
                label,
                icon,
                onSelect: () =>
                    setConfirm({
                        title: label,
                        description:
                            action === 'no-show' &&
                            entry.no_show_fee !== null ? (
                                <>
                                    Mark {entry.label} as no-show? The no-show
                                    fee of{' '}
                                    <PropertyMoney amount={entry.no_show_fee} />{' '}
                                    is charged.
                                </>
                            ) : (
                                `${label} for ${entry.label}? This changes the stay and may incur charges.`
                            ),
                        route: fix(args),
                        fields: { fix: action, unit_id: unit },
                    }),
            });
    if (editable && exception && allows('dismiss'))
        choices.push({
            key: 'dismiss',
            label: 'Dismiss',
            icon: X,
            onSelect: () =>
                setConfirm({
                    title: 'Dismiss',
                    description: `Resolve ${entry.label} without posting a charge?`,
                    reasonLimit: 1000,
                    route: dismiss({ property, exception }),
                }),
        });
    if (allows('open_folio'))
        choices.push({
            key: 'open_folio',
            label: 'Open folio',
            icon: Receipt,
            href: folio(args, { query: { folio: entry.folio_id } }).url,
        });

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-3">
            <div className="min-w-44 flex-1">
                <p className="font-medium wrap-anywhere">
                    {record ? (
                        <Link
                            href={record}
                            className="group inline-flex items-center gap-1 hover:text-primary hover:underline"
                        >
                            {title}
                            <ArrowUpRight
                                aria-hidden
                                className="size-3.5 text-muted-foreground group-hover:text-primary"
                            />
                        </Link>
                    ) : (
                        title
                    )}
                </p>
                <p className="text-xs text-muted-foreground">
                    {reference && `${reference} · `}
                    {entry.label} ·{' '}
                    {entry.amount === null ? (
                        entry.detail
                    ) : (
                        <PropertyMoney amount={entry.amount} />
                    )}
                    {entry.audit_date && (
                        <>
                            {' · '}
                            <DateText value={entry.audit_date} />
                        </>
                    )}
                    {fee && (
                        <>
                            {' · No-show fee '}
                            <PropertyMoney amount={entry.no_show_fee!} />
                        </>
                    )}
                </p>
            </div>
            <div className="ml-auto flex items-center justify-end gap-2">
                {editable && exception && allows('fix-price') && (
                    <FixPriceDialog
                        property={property}
                        exception={exception}
                        onDone={onChanged}
                    />
                )}
                <RowActions choices={choices} />
            </div>
            {confirm && (
                <AuditAction
                    {...confirm}
                    onDone={onChanged}
                    onClose={() => setConfirm(undefined)}
                />
            )}
            {preview && unit && (
                <UnitActionPreviewDialog
                    property={property}
                    reservationId={reservation}
                    unitId={unit}
                    reference={entry.label}
                    mode={preview}
                    onClose={() => {
                        setPreview(undefined);
                        onChanged();
                    }}
                />
            )}
        </li>
    );
}
