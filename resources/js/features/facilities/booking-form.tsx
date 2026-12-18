import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Facilities/FacilityBookingController';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Booking, MoneyFormat } from '@/features/facilities/booking-row';
import {
    BookingSchedule,
    type BookingFields,
} from '@/features/facilities/booking-schedule';
import { useBookingQuote } from '@/features/facilities/use-booking-quote';

export type BookingOptions = {
    reservationId: number;
    today: string;
    units: {
        id: number;
        roomType: string;
        arrival: string;
        departure: string;
    }[];
    facilities: App.Data.Facilities.FacilityData[];
    sessions: Record<number, App.Data.Facilities.FacilitySessionData[]>;
    folios: {
        id: number;
        type: string;
        number: string;
        reservation_unit_id: number | null;
    }[];
};

export function BookingForm({
    property,
    money,
    booking,
    session,
    onClose,
    ...options
}: BookingOptions & {
    property: string;
    money: MoneyFormat;
    booking?: Booking;
    session?: {
        facilityId: number;
        date: string;
        startsAt: string;
        endsAt: string;
    };
    onClose: () => void;
}) {
    const [discard, setDiscard] = useState(false);
    const { quoting, quoteResult, setQuoteResult, loadQuote } =
        useBookingQuote(property);

    const form = useRefusableForm<BookingFields>({
        reservation_id: options.reservationId,
        facility_id: booking
            ? String(booking.facilityId)
            : String(session?.facilityId ?? options.facilities[0]?.id ?? ''),
        reservation_unit_id: booking?.unitId ? String(booking.unitId) : '',
        folio_id: booking ? String(booking.folioId) : '',
        booking_date: booking?.date ?? session?.date ?? options.today,
        starts_at: booking?.startsAt ?? session?.startsAt ?? '',
        ends_at: booking?.endsAt ?? session?.endsAt ?? '',
        quantity: String(booking?.quantity ?? 1),
        children: String(booking?.children ?? 0),
        private: booking?.private ?? false,
        notes: booking?.notes ?? '',
    });

    const facility = options.facilities.find(
        (item) => String(item.id) === form.data.facility_id,
    );
    const isPerson = facility?.bookedBy === 'person';

    function change(fields: Partial<BookingFields>) {
        setQuoteResult(null);
        form.setData({ ...form.data, ...fields });
    }

    function payload(values: BookingFields) {
        return {
            reservation_id: values.reservation_id,
            facility_id: Number(values.facility_id),
            reservation_unit_id: values.reservation_unit_id
                ? Number(values.reservation_unit_id)
                : null,
            folio_id: values.folio_id ? Number(values.folio_id) : null,
            booking_date: values.booking_date,
            starts_at: values.starts_at,
            ends_at: values.ends_at,
            quantity: Number(values.quantity),
            children: isPerson ? Number(values.children) : 0,
            private: values.private,
            notes: values.notes || null,
        };
    }

    form.transform(payload);

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const action = booking
        ? update({ property, facilityBooking: booking.id })
        : store(property);

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-xl">
                <DialogHeader className="pr-5">
                    <DialogTitle>
                        {booking
                            ? `Edit ${booking.facilityName}`
                            : 'Book facility or activity'}
                    </DialogTitle>
                    <DialogDescription>
                        Choose the schedule and party size. The server validates
                        capacity and pricing.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (form.processing) return;
                        form.send(action, onClose);
                    }}
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 grid-cols-1 gap-4"
                    >
                        <BookingSchedule
                            options={options}
                            booking={booking}
                            data={form.data}
                            errors={form.errors}
                            change={change}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field className="min-w-0">
                                <FieldLabel htmlFor="quantity">
                                    {isPerson ? 'Adults / Guests' : 'Quantity'}
                                </FieldLabel>
                                <Input
                                    id="quantity"
                                    type="number"
                                    min={1}
                                    value={form.data.quantity}
                                    onChange={(e) =>
                                        change({ quantity: e.target.value })
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.quantity}
                                />
                            </Field>
                            {isPerson && (
                                <Field className="min-w-0">
                                    <FieldLabel htmlFor="children">
                                        Children
                                    </FieldLabel>
                                    <Input
                                        id="children"
                                        type="number"
                                        min={0}
                                        value={form.data.children}
                                        onChange={(e) =>
                                            change({ children: e.target.value })
                                        }
                                    />
                                    <InputError
                                        role="alert"
                                        message={form.errors.children}
                                    />
                                </Field>
                            )}
                        </div>
                        {facility?.privateAmount && (
                            <Label
                                htmlFor="private"
                                className="flex items-center gap-2 font-normal"
                            >
                                <Checkbox
                                    id="private"
                                    checked={form.data.private}
                                    onCheckedChange={(checked) =>
                                        change({ private: checked === true })
                                    }
                                />
                                Private booking (
                                <MoneyText
                                    amount={facility.privateAmount}
                                    {...money}
                                />
                                )
                            </Label>
                        )}
                        <Field className="min-w-0">
                            <FieldLabel htmlFor="facility_notes">
                                Notes
                            </FieldLabel>
                            <Textarea
                                id="facility_notes"
                                maxLength={500}
                                value={form.data.notes}
                                onChange={(e) =>
                                    change({ notes: e.target.value })
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.notes}
                            />
                        </Field>
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
                            <div role="status">
                                {quoteResult?.message ? (
                                    <span className="text-destructive">
                                        {quoteResult.message}
                                    </span>
                                ) : quoteResult?.amount ? (
                                    <span>
                                        Subtotal:{' '}
                                        <MoneyText
                                            amount={quoteResult.amount}
                                            {...money}
                                        />
                                        {quoteResult.total && (
                                            <>
                                                {' · Total: '}
                                                <MoneyText
                                                    amount={quoteResult.total}
                                                    {...money}
                                                />
                                            </>
                                        )}
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground">
                                        {quoteResult
                                            ? 'Manual charge (no default rate).'
                                            : 'Check server quote before saving.'}
                                    </span>
                                )}
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={quoting || !form.data.facility_id}
                                onClick={() =>
                                    void loadQuote(payload(form.data))
                                }
                            >
                                {quoting ? 'Quoting…' : 'Check quote'}
                            </Button>
                        </div>
                    </fieldset>
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        label={booking ? 'Save booking' : 'Book facility'}
                        onCancel={close}
                    />
                </form>
                <UnsavedChangesDialog
                    open={discard}
                    onOpenChange={setDiscard}
                    onDiscard={onClose}
                />
            </DialogContent>
        </Dialog>
    );
}
