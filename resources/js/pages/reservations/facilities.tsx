import { index as calendar } from '@/routes/activities';
import { Head, Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { Tour } from '@/features/reservations/package-actions';
import { ReservationNav } from '@/components/app/reservation-nav';
import { Button } from '@/components/ui/button';
import { BookingActionDialog } from '@/features/facilities/booking-action-dialog';
import {
    BookingForm,
    type BookingOptions,
} from '@/features/facilities/booking-form';
import { BookingRow, type Booking } from '@/features/facilities/booking-row';
import { usePermissions } from '@/hooks/use-permissions';

type Dialog =
    | { mode: 'edit'; booking?: Booking }
    | { mode: 'post' | 'cancel'; booking: Booking };

export default function Facilities({
    bookings,
    reference,
    ...options
}: BookingOptions & {
    bookings: Booking[];
    reference: string;
}) {
    const {
        currentProperty,
        supportAccess,
        propertyCurrency,
        currencyDecimals,
    } = usePage().props;
    const { can } = usePermissions();
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const close = () => setDialog(null);
    if (!currentProperty || !propertyCurrency || currencyDecimals === null)
        return null;
    const money = { currency: propertyCurrency, decimals: currencyDecimals };
    const editable =
        !supportAccess &&
        currentProperty.status !== 'pending_approval' &&
        can('facilities.book');
    const canPost = editable && can('folio.post-charge');
    const available = options.units.length > 0 && options.facilities.length > 0;
    const folioNumbers = new Map(
        options.folios.map((folio) => [folio.id, folio.number]),
    );
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Facilities · ${reference}`} />
            <PageHeader
                title="Facilities and activities"
                description={`Reservation ${reference}`}
                actions={
                    editable &&
                    available && (
                        <Button onClick={() => setDialog({ mode: 'edit' })}>
                            <Plus /> Book facility
                        </Button>
                    )
                }
            />
            <ReservationNav reservation={options.reservationId} />
            {editable &&
                can('reservations.manage') &&
                options.units.length > 0 && (
                    <Tour owner={{ reservation_id: options.reservationId }} />
                )}
            <Link className="underline" href={calendar(currentProperty.code)}>
                Activity calendar and facility timeline
            </Link>
            {editable && !available && (
                <p role="status" className="text-sm text-muted-foreground">
                    {!options.units.length
                        ? 'This reservation has no live stay to book against.'
                        : 'No facilities or activities are active at this property.'}
                </p>
            )}
            {bookings.length ? (
                <ul
                    className="grid min-w-0 divide-y rounded-lg border"
                    aria-label="Facility bookings"
                >
                    {bookings.map((booking) => (
                        <BookingRow
                            key={booking.id}
                            booking={booking}
                            money={money}
                            folioNumber={folioNumbers.get(booking.folioId)}
                            editable={editable}
                            canPost={canPost}
                            canEdit={
                                booking.posted ||
                                (options.units.length > 0 &&
                                    options.facilities.some(
                                        (f) => f.id === booking.facilityId,
                                    ))
                            }
                            onAction={(mode) => setDialog({ mode, booking })}
                        />
                    ))}
                </ul>
            ) : (
                <EmptyState
                    title="No facility bookings"
                    description={
                        editable && available
                            ? 'Book a facility or activity for this reservation.'
                            : undefined
                    }
                />
            )}
            {editable &&
                dialog &&
                (dialog.mode === 'edit' ? (
                    <BookingForm
                        {...options}
                        property={currentProperty.code}
                        money={money}
                        booking={dialog.booking}
                        onClose={close}
                    />
                ) : (
                    (dialog.mode === 'cancel' || canPost) && (
                        <BookingActionDialog
                            action={dialog.mode}
                            booking={dialog.booking}
                            property={currentProperty.code}
                            folioNumber={folioNumbers.get(
                                dialog.booking.folioId,
                            )}
                            money={money}
                            onClose={close}
                        />
                    )
                ))}
        </div>
    );
}
