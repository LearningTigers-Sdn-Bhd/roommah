import { Link } from '@inertiajs/react';
import { differenceInCalendarDays, format, parseISO } from 'date-fns';
import { ArrowUpRight, Moon, UsersRound, TriangleAlert } from 'lucide-react';
import { PropertyMoney } from '@/components/app/property-money';
import { folio } from '@/routes/reservations';
import type { StayViewStay } from './front-desk-types';

export type RoomCheck = {
    stay: StayViewStay;
    room: string;
    type: string;
    canViewFolio: boolean;
};

export type CheckSummary = {
    balance?: string | null;
    charges?: string;
    paid?: string;
    pendingTotal?: string;
    depositHeld?: string;
    isEarly?: boolean;
    earlyFee?: string | null;
    isOverdue?: boolean;
    roomState?: string;
    auditPending?: { notice: string | null; businessDate: string } | null;
    collection?: {
        billHidden: boolean;
        billTotal: string;
        billPaid: string;
        deposit: string | null;
        taxesTotal: string;
        taxesHidden: boolean;
    } | null;
};

function nonZero(amount?: string | null) {
    return !!amount && !/^-?0+(\.0+)?$/.test(amount);
}

function Amount({
    label,
    value,
    strong = false,
}: {
    label: string;
    value?: string | null;
    strong?: boolean;
}) {
    if (value == null) return null;
    return (
        <div
            className={
                strong
                    ? 'flex flex-wrap items-center justify-between gap-1 border-t border-foreground/10 pt-2.5 font-semibold'
                    : 'flex flex-wrap justify-between gap-1'
            }
        >
            <dt className={strong ? '' : 'text-muted-foreground'}>{label}</dt>
            <dd className={strong ? 'text-base' : ''}>
                <PropertyMoney amount={value} />
            </dd>
        </div>
    );
}

export function RoomCheckSummary({
    context,
    preview,
    property,
    arrival,
}: {
    context: RoomCheck;
    preview: CheckSummary;
    property: string;
    arrival: boolean;
}) {
    const { stay, canViewFolio } = context;
    const nights = differenceInCalendarDays(
        parseISO(stay.departure_date),
        parseISO(stay.arrival_date),
    );
    const guests = stay.adults + stay.children;
    const bill = preview.collection;
    const showBill =
        bill &&
        (!bill.billHidden ||
            bill.deposit ||
            (!bill.taxesHidden && nonZero(bill.taxesTotal)));
    const notice = preview.auditPending?.notice;
    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <strong className="text-base font-semibold wrap-anywhere">
                    {stay.guest_name || 'Guest'}
                </strong>
                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                    <span className="flex items-center gap-1">
                        <UsersRound className="size-3.5" />
                        {guests} {guests === 1 ? 'guest' : 'guests'}
                    </span>
                    <span className="flex items-center gap-1">
                        <Moon className="size-3.5" />
                        {nights} {nights === 1 ? 'night' : 'nights'}
                    </span>
                </div>
            </div>
            <div className="grid grid-cols-2 divide-x rounded-xl bg-muted/70 py-3">
                {[stay.arrival_date, stay.departure_date].map((date, i) => {
                    const time = (
                        i ? stay.departure_time : stay.arrival_time
                    )?.slice(0, 5);
                    return (
                        <div key={i} className="grid gap-1 px-3.5">
                            <span className="text-xs text-muted-foreground">
                                {i ? 'Departure' : 'Arrival'}
                                {time && ' · ' + time}
                            </span>
                            <span className="font-semibold tabular-nums">
                                {format(parseISO(date), 'd MMM yyyy')}
                            </span>
                        </div>
                    );
                })}
            </div>
            {(notice ||
                preview.isEarly ||
                preview.isOverdue ||
                preview.roomState === 'auto' ||
                preview.roomState === 'none') && (
                <div className="flex gap-2 rounded-lg bg-amber-500/10 p-3 text-sm text-amber-900 dark:text-amber-200">
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                    <div>
                        {notice && <p>{notice}</p>}
                        {preview.isEarly && (
                            <p>
                                Early departure. Review the folio before
                                confirming.
                                {preview.earlyFee &&
                                    nonZero(preview.earlyFee) && (
                                        <>
                                            {' '}
                                            Estimated fee{' '}
                                            <PropertyMoney
                                                amount={preview.earlyFee}
                                            />
                                            .
                                        </>
                                    )}
                            </p>
                        )}
                        {preview.isOverdue && (
                            <p>The scheduled departure has passed.</p>
                        )}
                        {preview.roomState === 'auto' && (
                            <p>A room will be assigned at check-in.</p>
                        )}
                        {preview.roomState === 'none' && (
                            <p>
                                No room assigned. Check the reservation before
                                continuing.
                            </p>
                        )}
                    </div>
                </div>
            )}
            {(showBill || preview.balance != null || canViewFolio) && (
                <section className="grid gap-3">
                    <div className="flex items-center justify-between gap-2">
                        <h3 className="font-semibold">
                            {arrival
                                ? 'Reservation folio'
                                : 'Check-out summary'}
                        </h3>
                        {canViewFolio && (
                            <Link
                                className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                href={folio([property, stay.reservation_id])}
                            >
                                View folio
                                <ArrowUpRight className="size-3.5" />
                            </Link>
                        )}
                    </div>
                    {arrival && showBill && bill && (
                        <dl className="grid gap-2">
                            {!bill.billHidden && nonZero(bill.billPaid) && (
                                <Amount
                                    label="Already paid"
                                    value={bill.billPaid}
                                />
                            )}
                            {!bill.taxesHidden && nonZero(bill.taxesTotal) && (
                                <Amount
                                    label="Check-in taxes"
                                    value={bill.taxesTotal}
                                />
                            )}
                            {nonZero(bill.deposit) && (
                                <Amount
                                    label="Security deposit"
                                    value={bill.deposit}
                                />
                            )}
                            {!bill.billHidden && (
                                <Amount
                                    strong
                                    label="Remaining stay charges"
                                    value={bill.billTotal}
                                />
                            )}
                        </dl>
                    )}
                    {!arrival && preview.balance != null && (
                        <dl className="grid gap-2">
                            <Amount
                                label={
                                    nonZero(preview.pendingTotal)
                                        ? 'Charges including pending items'
                                        : 'Charges'
                                }
                                value={preview.charges}
                            />
                            <Amount
                                label={
                                    preview.paid?.startsWith('-') ||
                                    !nonZero(preview.paid)
                                        ? 'Paid'
                                        : 'Net refunds'
                                }
                                value={preview.paid?.replace(/^-/, '')}
                            />
                            {nonZero(preview.depositHeld) && (
                                <Amount
                                    label="Deposit held"
                                    value={preview.depositHeld}
                                />
                            )}
                            <Amount
                                strong
                                label={
                                    preview.balance.startsWith('-')
                                        ? 'Credit balance'
                                        : nonZero(preview.balance)
                                          ? 'Balance due'
                                          : 'Balance'
                                }
                                value={preview.balance.replace(/^-/, '')}
                            />
                        </dl>
                    )}
                </section>
            )}
        </div>
    );
}
