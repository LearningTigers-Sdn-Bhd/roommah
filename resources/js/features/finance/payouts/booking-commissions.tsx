import { Link, useForm } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { OfficeField, type FieldSpec } from '@/components/app/office-field';
import { PageLinks } from '@/components/app/page-links';
import { PropertyMoney } from '@/components/app/property-money';
import { RecordDetails } from '@/components/app/record-details';
import { Records } from '@/components/app/records';
import { Button } from '@/components/ui/button';
import type { Payouts } from '@/features/finance/payouts/types';
import { usePermissions } from '@/hooks/use-permissions';
import { options } from '@/lib/options';
import { index } from '@/routes/finance/payouts';
import { show } from '@/routes/reservations';
export function BookingCommissions({
    bookings,
    periods,
    filters: f,
    totals,
    property,
}: Payouts & { property: string }) {
    const { can } = usePermissions();
    const filter = {
        period: f.period,
        date: f.date,
        service: f.service ?? '',
        search: f.search ?? '',
    };
    const form = useForm({ filter });
    const fields: FieldSpec[] = [
        { name: 'period', label: 'Period', options: options(periods) },
        { name: 'date', label: 'Containing date', type: 'date' },
        {
            name: 'service',
            label: 'Service',
            options: {
                '': 'All services',
                booking_engine: 'Booking engine',
                channel_manager: 'Channel manager',
            },
        },
        { name: 'search', label: 'Guest or booking' },
    ];
    return (
        <>
            <h2 className="font-semibold">
                Bookings · <DateText value={f.from} /> –{' '}
                <DateText value={f.to} />
            </h2>
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.get(index.url(property), { preserveState: 'errors' });
                }}
            >
                {fields.map((field) => {
                    const key = field.name as keyof typeof filter;
                    return (
                        <OfficeField
                            key={key}
                            field={field}
                            value={form.data.filter[key]}
                            change={(v) =>
                                form.setData('filter', {
                                    ...form.data.filter,
                                    [key]: v,
                                })
                            }
                            error={form.errors[`filter.${key}`]}
                        />
                    );
                })}
                <Button disabled={form.processing}>Apply filters</Button>
            </form>
            {totals.map((t, i) => (
                <RecordDetails
                    key={i}
                    items={{
                        Value: <PropertyMoney amount={t.value} />,
                        'Booking engine': (
                            <PropertyMoney
                                amount={t.commissions.booking_engine}
                            />
                        ),
                        'Channel manager': (
                            <PropertyMoney
                                amount={t.commissions.channel_manager}
                            />
                        ),
                        Outstanding: <PropertyMoney amount={t.outstanding} />,
                    }}
                />
            ))}
            <Records
                title="Commission bookings"
                rows={bookings.data}
                identify={(r) => r.reservationId}
                columns={{
                    Booking: (r) =>
                        can('reservations.view') ? (
                            <Link
                                className="underline"
                                href={show([property, r.reservationId])}
                            >
                                {r.bookingReference}
                            </Link>
                        ) : (
                            r.bookingReference
                        ),
                    Guest: (r) => r.guestName,
                    Source: (r) => r.sourceName,
                    Arrival: (r) => r.checkIn && <DateText value={r.checkIn} />,
                    Departure: (r) =>
                        r.checkOut && <DateText value={r.checkOut} />,
                    Value: (r) => <PropertyMoney amount={r.amounts.value} />,
                    'Booking engine': (r) => (
                        <PropertyMoney
                            amount={r.amounts.commissions.booking_engine}
                        />
                    ),
                    'Channel manager': (r) => (
                        <PropertyMoney
                            amount={r.amounts.commissions.channel_manager}
                        />
                    ),
                    Outstanding: (r) => (
                        <PropertyMoney amount={r.amounts.outstanding} />
                    ),
                }}
            />
            <PageLinks
                pagination={bookings}
                href={(page) =>
                    index.url(property, { query: { filter, page } })
                }
            />
        </>
    );
}
