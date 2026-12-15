import { useForm } from '@inertiajs/react';
import {
    cancel,
    post,
} from '@/actions/App/Http/Controllers/Facilities/FacilityBookingController';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import type { Booking, MoneyFormat } from '@/features/facilities/booking-row';

export function BookingActionDialog({
    action,
    booking,
    property,
    folioNumber,
    money,
    onClose,
}: {
    action: 'post' | 'cancel';
    booking: Booking;
    property: string;
    folioNumber?: string;
    money: MoneyFormat;
    onClose: () => void;
}) {
    const form = useForm({});
    const isCancel = action === 'cancel';
    const route = isCancel
        ? cancel({ property, facilityBooking: booking.id })
        : post({ property, facilityBooking: booking.id });

    return (
        <AlertDialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <AlertDialogContent className="max-h-[92dvh] overflow-y-auto wrap-anywhere">
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {isCancel
                            ? `Cancel ${booking.facilityName}?`
                            : `Post ${booking.facilityName} to folio?`}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {isCancel ? (
                            booking.posted ? (
                                'Cancelling this booking will also reverse the posted folio charge.'
                            ) : (
                                'This releases the reserved time slot for this booking.'
                            )
                        ) : (
                            <>
                                Post{' '}
                                {booking.amount ? (
                                    <MoneyText
                                        amount={booking.amount}
                                        {...money}
                                    />
                                ) : (
                                    'this booking'
                                )}{' '}
                                to folio {folioNumber ?? `#${booking.folioId}`}.
                            </>
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {Object.entries(form.errors).map(([key, message]) => (
                    <InputError
                        key={key}
                        role="alert"
                        message={
                            typeof message === 'string' ? message : undefined
                        }
                    />
                ))}
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={form.processing}>
                        Go back
                    </AlertDialogCancel>
                    <Button
                        variant={isCancel ? 'destructive' : 'default'}
                        disabled={form.processing}
                        onClick={() =>
                            form.submit(route, {
                                preserveScroll: true,
                                onSuccess: onClose,
                            })
                        }
                    >
                        {isCancel ? 'Cancel booking' : 'Post to folio'}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
