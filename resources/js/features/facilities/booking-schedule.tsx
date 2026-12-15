import type { FormDataErrors } from '@inertiajs/core';
import { DatePicker } from '@/components/app/date-picker';
import { DateText } from '@/components/app/date-text';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Combobox } from '@/components/ui/combobox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import type { BookingOptions } from '@/features/facilities/booking-form';
import type { Booking } from '@/features/facilities/booking-row';

export type BookingFields = {
    reservation_id: number;
    facility_id: string;
    reservation_unit_id: string;
    folio_id: string;
    booking_date: string;
    starts_at: string;
    ends_at: string;
    quantity: string;
    children: string;
    private: boolean;
    notes: string;
};

export function BookingSchedule({
    options,
    booking,
    data,
    errors,
    change,
}: {
    options: BookingOptions;
    booking?: Booking;
    data: BookingFields;
    errors: FormDataErrors<BookingFields>;
    change: (fields: Partial<BookingFields>) => void;
}) {
    const { facilities, sessions, units, folios, today } = options;
    const slots = sessions[Number(data.facility_id)] ?? [];
    const slot = slots.find(
        (item) =>
            item.startsAt === data.starts_at && item.endsAt === data.ends_at,
    );
    const unit = units.find(
        (item) => String(item.id) === data.reservation_unit_id,
    );
    const stays = units.map((item) => ({
        value: String(item.id),
        label: `#${item.id} · ${item.roomType}`,
    }));
    const targets = folios.map((item) => ({
        value: String(item.id),
        label: `${item.number} · ${item.type.replace('_', ' ')}${item.reservation_unit_id === null ? '' : ` · Stay #${item.reservation_unit_id}`}`,
    }));
    if (!booking?.unitId)
        stays.unshift({ value: 'auto', label: 'Whole reservation' });
    if (!booking)
        targets.unshift({ value: 'auto', label: 'Automatic routing' });
    return (
        <div className="grid min-w-0 gap-4 sm:grid-cols-2">
            {!booking && (
                <Field className="min-w-0 sm:col-span-2">
                    <FieldLabel asChild>
                        <span>Facility or activity</span>
                    </FieldLabel>
                    <Combobox
                        label="Facility or activity"
                        placeholder="Choose a facility or activity"
                        value={data.facility_id}
                        options={facilities.map((item) => ({
                            value: String(item.id),
                            label: item.name,
                        }))}
                        onValueChange={(facility_id) =>
                            change({
                                facility_id,
                                starts_at: '',
                                ends_at: '',
                                private: false,
                                quantity: '1',
                                children: '0',
                            })
                        }
                    />
                    <InputError role="alert" message={errors.facility_id} />
                </Field>
            )}
            <Field className="min-w-0">
                <FieldLabel htmlFor="reservation_unit_id">Stay</FieldLabel>
                <EnumSelect
                    id="reservation_unit_id"
                    value={data.reservation_unit_id || 'auto'}
                    options={stays}
                    className="w-full min-w-0 [&_[data-slot=select-value]]:truncate"
                    placeholder="Choose a live stay"
                    aria-invalid={!!errors.reservation_unit_id}
                    onValueChange={(id) =>
                        change({ reservation_unit_id: id === 'auto' ? '' : id })
                    }
                />
                {unit && (
                    <p className="text-xs text-muted-foreground">
                        <DateText value={unit.arrival} /> –{' '}
                        <DateText value={unit.departure} />
                    </p>
                )}
                <InputError role="alert" message={errors.reservation_unit_id} />
            </Field>
            <Field className="min-w-0">
                <FieldLabel htmlFor="folio_id">Charge to</FieldLabel>
                <EnumSelect
                    id="folio_id"
                    value={data.folio_id || 'auto'}
                    options={targets}
                    className="w-full min-w-0 [&_[data-slot=select-value]]:truncate"
                    placeholder="Choose an open folio"
                    aria-invalid={!!errors.folio_id}
                    onValueChange={(id) =>
                        change({ folio_id: id === 'auto' ? '' : id })
                    }
                />
                {booking &&
                    !folios.some(
                        (item) => String(item.id) === data.folio_id,
                    ) && (
                        <p className="text-sm text-muted-foreground">
                            Folio #{booking.folioId} is not open. Pick another
                            folio.
                        </p>
                    )}
                <InputError role="alert" message={errors.folio_id} />
            </Field>
            <Field className="min-w-0">
                <FieldLabel asChild>
                    <span>Booking date</span>
                </FieldLabel>
                <DatePicker
                    label="Booking date"
                    value={data.booking_date}
                    businessDate={today}
                    onValueChange={(value) =>
                        change({ booking_date: value ?? '' })
                    }
                />
                <InputError role="alert" message={errors.booking_date} />
            </Field>
            {slots.length ? (
                <Field className="min-w-0">
                    <FieldLabel htmlFor="session">Session</FieldLabel>
                    <EnumSelect
                        id="session"
                        value={slot ? String(slot.id) : ''}
                        placeholder="Choose a session"
                        options={slots.map((item) => ({
                            value: String(item.id),
                            label: `${item.startsAt}–${item.endsAt}`,
                        }))}
                        aria-invalid={!!(errors.starts_at || errors.ends_at)}
                        onValueChange={(id) => {
                            const selected = slots.find(
                                (item) => String(item.id) === id,
                            );
                            if (selected)
                                change({
                                    starts_at: selected.startsAt,
                                    ends_at: selected.endsAt,
                                });
                        }}
                    />
                    <InputError role="alert" message={errors.starts_at} />
                    <InputError role="alert" message={errors.ends_at} />
                </Field>
            ) : (
                <div className="grid min-w-0 grid-cols-2 gap-2">
                    {(
                        [
                            ['starts_at', 'Start time'],
                            ['ends_at', 'End time'],
                        ] as const
                    ).map(([key, label]) => (
                        <Field key={key} className="min-w-0">
                            <FieldLabel htmlFor={key}>{label}</FieldLabel>
                            <Input
                                type="time"
                                required
                                id={key}
                                value={data[key]}
                                aria-invalid={!!errors[key]}
                                onChange={(event) =>
                                    change({ [key]: event.target.value })
                                }
                            />
                            <InputError role="alert" message={errors[key]} />
                        </Field>
                    ))}
                </div>
            )}
        </div>
    );
}
