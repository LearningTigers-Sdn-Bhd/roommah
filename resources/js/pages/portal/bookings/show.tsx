import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import {
    PaymentSchedule,
    type PaymentScheduleDetails,
} from '@/components/app/payment-schedule';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    cancel,
    confirmation,
    index,
    requestCancellation,
} from '@/routes/portal/bookings';

type Props = {
    company: { id: number; name: string };
    booking: {
        id: number;
        reference: string;
        external_reference: string | null;
        status: string;
        status_label: string;
        arrival: string | null;
        departure: string | null;
        units: {
            room_type: string;
            rate_plan: string;
            adults: number;
            children: number;
            arrival: string;
            departure: string;
            status: string;
            guests: string[];
        }[];
        total: string;
        paid: string;
        cancel_mode: string;
        free_until: string | null;
        cancellation_requested: boolean;
    };
    paymentSchedule: PaymentScheduleDetails | null;
};

export default function PortalBookingShow({
    company,
    booking,
    paymentSchedule,
}: Props) {
    const { currentProperty, propertyCurrency, errors } = usePage().props;
    const propertyCode = currentProperty?.code ?? '';
    const currency = propertyCurrency ?? 'MYR';
    const [busy, setBusy] = useState(false);

    function postAction(url: string) {
        setBusy(true);
        router.post(
            url,
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    const bookingError = (errors as Record<string, string>).booking;

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Booking ${booking.reference}`} />
            {propertyCode && (
                <div className="text-sm">
                    <Link href={index(propertyCode)} className="underline">
                        Corporate bookings
                    </Link>
                </div>
            )}
            <PageHeader
                title={`Booking ${booking.reference}`}
                description={`${company.name}${booking.external_reference ? ` · Ref: ${booking.external_reference}` : ''}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge tone="neutral">
                            {booking.status_label}
                        </StatusBadge>
                        {booking.cancellation_requested && (
                            <StatusBadge tone="warning">
                                Cancellation requested
                            </StatusBadge>
                        )}
                        {propertyCode && (
                            <Button asChild size="sm" variant="outline">
                                <a
                                    href={confirmation.url({
                                        property: propertyCode,
                                        reservation: booking.id,
                                    })}
                                >
                                    Confirmation PDF
                                </a>
                            </Button>
                        )}
                        {propertyCode && booking.cancel_mode === 'direct' && (
                            <ConfirmButton
                                size="sm"
                                variant="destructive"
                                disabled={busy}
                                title={`Cancel booking ${booking.reference}?`}
                                description="Cancels this booking immediately under your free cancellation window."
                                confirmLabel="Cancel booking"
                                onConfirm={() =>
                                    postAction(
                                        cancel.url({
                                            property: propertyCode,
                                            reservation: booking.id,
                                        }),
                                    )
                                }
                            >
                                Cancel booking
                            </ConfirmButton>
                        )}
                        {propertyCode &&
                            booking.cancel_mode === 'request' &&
                            !booking.cancellation_requested && (
                                <ConfirmButton
                                    size="sm"
                                    variant="outline"
                                    disabled={busy}
                                    title={`Request cancellation for ${booking.reference}?`}
                                    description="The free cancellation cutoff has passed. This sends a cancellation request to the property."
                                    confirmLabel="Request cancellation"
                                    onConfirm={() =>
                                        postAction(
                                            requestCancellation.url({
                                                property: propertyCode,
                                                reservation: booking.id,
                                            }),
                                        )
                                    }
                                >
                                    Request cancellation
                                </ConfirmButton>
                            )}
                    </div>
                }
            />

            <InputError message={bookingError} />

            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Stay</p>
                    <p className="mt-1 font-medium">
                        {booking.arrival ? (
                            <DateText value={booking.arrival} />
                        ) : (
                            '—'
                        )}{' '}
                        →{' '}
                        {booking.departure ? (
                            <DateText value={booking.departure} />
                        ) : (
                            '—'
                        )}
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Total</p>
                    <p className="mt-1 text-lg font-semibold">
                        <MoneyText
                            amount={booking.total}
                            currency={currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Paid</p>
                    <p className="mt-1 text-lg font-semibold">
                        <MoneyText
                            amount={booking.paid}
                            currency={currency}
                            decimals={2}
                        />
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Free cancel until</p>
                    <p className="mt-1 font-medium">
                        {booking.free_until ? (
                            <DateText value={booking.free_until} />
                        ) : (
                            '—'
                        )}
                    </p>
                </div>
            </div>

            {paymentSchedule && (
                <div className="rounded-xl border p-5 text-sm">
                    <PaymentSchedule
                        schedule={paymentSchedule}
                        money={{ currency, decimals: 2 }}
                    />
                </div>
            )}

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Booked rooms</h2>
                <ul className="divide-y rounded-lg border text-sm">
                    {booking.units.map((u, idx) => (
                        <li
                            key={`${u.room_type}-${idx}`}
                            className="flex flex-wrap items-center justify-between gap-2 p-3.5"
                        >
                            <div>
                                <p className="font-medium">
                                    {u.room_type} · {u.rate_plan}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    <DateText value={u.arrival} /> →{' '}
                                    <DateText value={u.departure} /> ·{' '}
                                    {u.adults} adults
                                    {u.children > 0
                                        ? `, ${u.children} children`
                                        : ''}
                                </p>
                                {u.guests.length > 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Guests: {u.guests.join(', ')}
                                    </p>
                                )}
                            </div>
                            <StatusBadge tone="neutral">{u.status}</StatusBadge>
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}
