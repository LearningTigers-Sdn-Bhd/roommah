import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, useEffect, useCallback } from 'react';
import { Tour } from '@/features/reservations/package-actions';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    EventEditor,
    type EventDetail,
    type Options,
} from '@/features/events/editor';
import { BookingEditor, type Booking } from '@/features/events/booking';
import { EventFolio, type Statement } from '@/features/events/folio';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { usePermissions } from '@/hooks/use-permissions';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import api from '@/routes/events';
import bookings from '@/routes/facility-bookings';
type Summary = {
    showPrices: boolean;
    scheduledBeforeTax: string;
    paid: string;
    charges: string;
    facilities: Booking[];
};
export default function Show({
    event: r,
    folio,
    facilities,
    currency,
    companies,
    canViewCompany,
}: Options & {
    event: EventDetail;
    folio: Statement | null;
    facilities: App.Data.Facilities.FacilityData[];
    currency: string;
}) {
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const code = currentProperty!.code;
    const { can } = usePermissions();
    const [rows, setRows] = useState<Booking[]>([]);
    const [summary, setSummary] = useState<Summary>();
    const { send, pending, message } = useGuestRequest();
    const action = useRefusableForm({});
    const load = useCallback(async () => {
        setSummary(undefined);
        const result = await send<{ bookings: Booking[] }>(
            api.bookings([code, r.id]),
        );
        if (result) setRows(result.bookings);
    }, [send, code, r.id]);
    useEffect(() => {
        void load();
    }, [load, r.status]);
    const edit = r.canEdit && !supportAccess;
    const book = edit && can('facilities.book') && folio?.status === 'open';
    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title={r.number} />
            <Link className="underline" href={api.index(code)}>
                All events
            </Link>
            <PageHeader
                title={r.name}
                description={
                    r.number +
                    ' · ' +
                    r.statusLabel +
                    ' · ' +
                    r.startsOn +
                    ' – ' +
                    r.endsOn
                }
            />
            <p>
                {r.payerName} · {r.notes}
            </p>
            <fieldset
                disabled={action.processing || pending}
                className="flex min-w-0 flex-wrap gap-2"
            >
                {edit && canViewCompany && !companies && (
                    <Button
                        variant="outline"
                        onClick={() => router.reload({ only: ['companies'] })}
                    >
                        Edit details
                    </Button>
                )}
                {r.canConfirm && !supportAccess && (
                    <Button
                        onClick={() => {
                            if (window.confirm('Confirm this event?'))
                                action.send(api.confirm([code, r.id]));
                        }}
                    >
                        Confirm event
                    </Button>
                )}
                {r.canCancel && !supportAccess && (
                    <Button
                        variant="destructive"
                        onClick={() => {
                            if (
                                window.confirm(
                                    'Cancel this event and its bookings?',
                                )
                            )
                                action.send(api.cancel([code, r.id]));
                        }}
                    >
                        Cancel event
                    </Button>
                )}
                <Button variant="outline" onClick={load}>
                    Refresh bookings
                </Button>
                {(r.payerCompanyId ? [1, 0] : [1]).map((prices) => (
                    <Button
                        key={prices}
                        variant="outline"
                        onClick={async () =>
                            setSummary(
                                await send<Summary>(
                                    api.bookingSummary([code, r.id], {
                                        query: { prices },
                                    }),
                                ),
                            )
                        }
                    >
                        {prices ? 'Booking summary' : 'Summary without prices'}
                    </Button>
                ))}
            </fieldset>
            <p role="status">
                {action.refusal ||
                    Object.values(action.errors).join(' ') ||
                    (pending ? 'Loading…' : message)}
            </p>
            {edit && (!canViewCompany || companies) && (
                <EventEditor
                    event={r}
                    companies={companies}
                    canViewCompany={canViewCompany}
                />
            )}
            {summary && (
                <Card className="p-4">
                    <h2>Booking summary</h2>
                    {summary.facilities.map((b) => (
                        <p key={b.id}>
                            <DateText value={b.date} /> · {b.facilityName} ·{' '}
                            {b.quantity} · {b.status}{' '}
                            {b.amount !== null && (
                                <MoneyText
                                    amount={b.amount}
                                    currency={currency}
                                    decimals={currencyDecimals ?? 2}
                                />
                            )}
                        </p>
                    ))}
                    {summary.showPrices && (
                        <p>
                            Scheduled before tax{' '}
                            <MoneyText
                                amount={summary.scheduledBeforeTax}
                                currency={currency}
                                decimals={currencyDecimals ?? 2}
                            />{' '}
                            · Charges{' '}
                            <MoneyText
                                amount={summary.charges}
                                currency={currency}
                                decimals={currencyDecimals ?? 2}
                            />{' '}
                            · Paid{' '}
                            <MoneyText
                                amount={summary.paid}
                                currency={currency}
                                decimals={currencyDecimals ?? 2}
                            />
                        </p>
                    )}
                </Card>
            )}
            <h2 className="text-xl font-semibold">Facility bookings</h2>
            {book && <Tour owner={{ event_id: r.id }} saved={load} />}
            {book && facilities.some((x) => x.active) && (
                <BookingEditor event={r} facilities={facilities} saved={load} />
            )}
            {!pending && !rows.length && 'No bookings yet.'}
            {rows.map((b) => (
                <Card className="gap-3 p-4" key={b.id}>
                    <strong>
                        <DateText value={b.date} /> · {b.startsAt} – {b.endsAt}{' '}
                        · {b.facilityName}
                    </strong>
                    <p>
                        {b.quantity} · {b.status} ·{' '}
                        {b.amount === null ? (
                            'Manual'
                        ) : (
                            <MoneyText
                                amount={b.amount}
                                currency={currency}
                                decimals={currencyDecimals ?? 2}
                            />
                        )}{' '}
                        {b.posted && ' · Posted'} {b.notes}
                    </p>
                    {book && b.status !== 'cancelled' && (
                        <>
                            {!b.posted && (
                                <BookingEditor
                                    event={r}
                                    facilities={facilities}
                                    row={b}
                                    saved={load}
                                />
                            )}
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    disabled={action.processing || pending}
                                    variant="destructive"
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                'Cancel this booking and reverse its posted charge?',
                                            )
                                        )
                                            action.send(
                                                bookings.cancel([code, b.id]),
                                                load,
                                            );
                                    }}
                                >
                                    Cancel booking
                                </Button>
                                {can('folio.post-charge') &&
                                    !b.posted &&
                                    b.status === 'confirmed' &&
                                    b.amount !== null && (
                                        <Button
                                            disabled={
                                                action.processing || pending
                                            }
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        'Post the booking to the event folio?',
                                                    )
                                                )
                                                    action.send(
                                                        bookings.post([
                                                            code,
                                                            b.id,
                                                        ]),
                                                        load,
                                                    );
                                            }}
                                        >
                                            Post to folio
                                        </Button>
                                    )}
                            </div>
                        </>
                    )}
                </Card>
            ))}
            {folio && (
                <EventFolio
                    eventId={r.id}
                    folio={folio}
                    currency={currency}
                    confirmed={r.status === 'confirmed'}
                />
            )}
        </div>
    );
}
