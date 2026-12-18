import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import { storeWalkIn } from '@/routes/reservations';
import { store } from '@/actions/App/Http/Controllers/Reservations/BookingFormController';
import { index } from '@/actions/App/Http/Controllers/Reservations/ReservationListController';
import type { PickedGuest } from '@/components/app/guest-picker';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import {
    CreateGuestSection,
    type GuestDraft,
} from '@/features/reservations/create-guest-section';
import { CreateLineCard } from '@/features/reservations/create-line-card';
import { CreateStaySection } from '@/features/reservations/create-stay-section';
import type {
    BookingFormProps,
    BookingLineDraft,
} from '@/features/reservations/create-types';
import { usePermissions } from '@/hooks/use-permissions';

function blankLine(id: number): BookingLineDraft {
    return {
        key: `line-${id}`,
        room_type_id: '',
        rate_plan_id: '',
        adults: '2',
        child_ages: '',
        beds: '1',
        override_total: '',
        override_reason: '',
        restriction_override_reason: '',
    };
}

export default function Create(props: BookingFormProps) {
    const { currentProperty, businessDate, currencyDecimals } = usePage().props;
    const { can } = usePermissions();
    const today = businessDate ?? props.today;
    const query = new URLSearchParams(usePage().url.split('?')[1]);
    const walkIn =
        query.get('walk_in') === '1' || props.sources[0]?.is_walk_in === true;
    const title = walkIn ? 'Walk-in check-in' : 'New reservation';
    const requested = query.get('arrival') ?? '';
    const arrival =
        /^\d{4}-\d{2}-\d{2}$/.test(requested) &&
        requested >= today &&
        !Number.isNaN(parseISO(requested).getTime())
            ? requested
            : today;
    const roomType = props.addUnitOptions.roomTypes.find(
        (r) => String(r.id) === query.get('room_type'),
    );
    const requestedEnd = query.get('departure') ?? '';
    const departure =
        !walkIn &&
        /^\d{4}-\d{2}-\d{2}$/.test(requestedEnd) &&
        requestedEnd > arrival &&
        !Number.isNaN(parseISO(requestedEnd).getTime())
            ? requestedEnd
            : format(addDays(parseISO(arrival), 1), 'yyyy-MM-dd');

    const [pickedGuest, setPickedGuest] = useState<PickedGuest | null>(null);
    const [nextLineKey, setNextLineKey] = useState(2);

    const form = useForm({
        booking_source_id: props.sources[0] ? String(props.sources[0].id) : '',
        external_reference: '',
        arrival_date: arrival,
        departure_date: departure,
        company_id: '',
        credit_override_reason: '',
        group_name: '',
        billing_mode: props.billingModes[0]?.value ?? 'master_pays',
        notes: '',
        lines: [
            {
                ...blankLine(1),
                room_type_id: roomType ? String(roomType.id) : '',
            },
        ],
        guest: {
            guest_id: null,
            full_name: '',
            email: '',
            phone: '',
            nationality_code: props.defaultNationalityCode,
        } as GuestDraft,
    });

    if (
        !currentProperty ||
        currencyDecimals === null ||
        !can('reservations.manage')
    ) {
        return null;
    }

    const writable = currentProperty.status !== 'pending_approval';
    const property = currentProperty.code;

    form.transform((values) => ({
        booking_source_id: Number(values.booking_source_id),
        external_reference: values.external_reference || null,
        arrival_date: values.arrival_date,
        departure_date: values.departure_date,
        company_id: values.company_id ? Number(values.company_id) : null,
        credit_override_reason:
            values.company_id && can('company.credit-override')
                ? values.credit_override_reason || null
                : null,
        group_name: values.group_name || null,
        billing_mode: values.billing_mode,
        notes: values.notes || null,
        lines: values.lines.map((line) => ({
            room_type_id: Number(line.room_type_id),
            rate_plan_id: Number(line.rate_plan_id),
            adults: Number(line.adults),
            child_ages: line.child_ages
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean)
                .map(Number),
            beds: Number(line.beds) || 1,
            override_total: line.override_total || null,
            override_reason: line.override_reason || null,
            restriction_override_reason:
                line.restriction_override_reason || null,
        })),
        guests: [
            values.guest.guest_id
                ? { guest_id: values.guest.guest_id, stays_in: 0 }
                : {
                      full_name: values.guest.full_name,
                      email: values.guest.email || null,
                      phone: values.guest.phone || null,
                      nationality_code: values.guest.nationality_code,
                      stays_in: 0,
                  },
        ],
    }));

    const errorMap = form.errors as Record<string, string | undefined>;

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={title} />
            <PageHeader
                title={title}
                description={
                    walkIn
                        ? 'Create a reservation and check in now. Record payments separately in the folio.'
                        : 'Dates, rooms, live server pricing, and guest details.'
                }
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={index(property)}>
                            <ArrowLeft />
                            All reservations
                        </Link>
                    </Button>
                }
            />

            <form
                className="grid min-w-0 gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!writable || form.processing) return;
                    form.submit(
                        walkIn ? storeWalkIn(property) : store(property),
                    );
                }}
            >
                <CreateStaySection
                    today={today}
                    arrivalDate={form.data.arrival_date}
                    departureDate={form.data.departure_date}
                    bookingSourceId={form.data.booking_source_id}
                    externalReference={form.data.external_reference}
                    companyId={form.data.company_id}
                    sources={props.sources}
                    companies={props.companies}
                    errors={errorMap}
                    onChange={(patch) =>
                        form.setData({
                            ...form.data,
                            ...patch,
                            ...('company_id' in patch &&
                            patch.company_id !== form.data.company_id
                                ? { credit_override_reason: '' }
                                : {}),
                        })
                    }
                />

                {form.data.company_id && can('company.credit-override') && (
                    <label className="grid gap-2 text-sm">
                        Credit override reason (only if authorized to exceed the
                        limit)
                        <Textarea
                            maxLength={500}
                            value={form.data.credit_override_reason}
                            onChange={(e) =>
                                form.setData(
                                    'credit_override_reason',
                                    e.target.value,
                                )
                            }
                            aria-invalid={!!errorMap.credit_override_reason}
                        />
                    </label>
                )}
                <InputError
                    role="alert"
                    message={errorMap.credit_override_reason}
                />
                <section className="grid min-w-0 gap-4">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="text-base font-semibold">Rooms</h2>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                form.setData('lines', [
                                    ...form.data.lines,
                                    blankLine(nextLineKey),
                                ]);
                                setNextLineKey((n) => n + 1);
                            }}
                        >
                            <Plus />
                            Add room
                        </Button>
                    </div>
                    {form.data.lines.map((line, idx) => (
                        <CreateLineCard
                            key={line.key}
                            property={property}
                            index={idx}
                            line={line}
                            arrivalDate={form.data.arrival_date}
                            departureDate={form.data.departure_date}
                            companyId={form.data.company_id}
                            roomTypes={props.addUnitOptions.roomTypes}
                            ratePlans={props.addUnitOptions.ratePlans}
                            currency={props.currency}
                            decimals={currencyDecimals}
                            canChangePrice={props.canChangePrice}
                            canOverrideRestrictions={
                                props.canOverrideRestrictions
                            }
                            canRemove={form.data.lines.length > 1}
                            errors={errorMap}
                            onChange={(patch) =>
                                form.setData(
                                    'lines',
                                    form.data.lines.map((l, i) =>
                                        i === idx ? { ...l, ...patch } : l,
                                    ),
                                )
                            }
                            onRemove={() =>
                                form.setData(
                                    'lines',
                                    form.data.lines.filter((_, i) => i !== idx),
                                )
                            }
                        />
                    ))}
                </section>

                <CreateGuestSection
                    property={property}
                    guest={form.data.guest}
                    picked={pickedGuest}
                    canManageGuests={props.canManageGuests}
                    countries={props.countries}
                    errors={errorMap}
                    onPick={(guest) => {
                        setPickedGuest(guest);
                        form.setData('guest', {
                            guest_id: guest.id,
                            full_name: guest.fullName,
                            email: guest.email ?? '',
                            phone: guest.phone ?? '',
                            nationality_code:
                                guest.nationalityCode ??
                                props.defaultNationalityCode,
                        });
                    }}
                    onClearPick={() => {
                        setPickedGuest(null);
                        form.setData('guest', {
                            guest_id: null,
                            full_name: '',
                            email: '',
                            phone: '',
                            nationality_code: props.defaultNationalityCode,
                        });
                    }}
                    onChange={(patch) =>
                        form.setData('guest', { ...form.data.guest, ...patch })
                    }
                />

                <Card className="min-w-0 gap-4 p-4 text-sm">
                    <Field>
                        <FieldLabel htmlFor="booking_notes">
                            Notes (optional)
                        </FieldLabel>
                        <Textarea
                            id="booking_notes"
                            maxLength={2000}
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                        />
                        <InputError role="alert" message={errorMap.notes} />
                    </Field>
                </Card>

                {walkIn &&
                    (!props.sources.length ||
                        form.data.arrival_date !== today) && (
                        <p role="alert">
                            {!props.sources.length
                                ? 'No active walk-in source. Contact the property manager.'
                                : 'Select the current business date as the arrival date.'}
                        </p>
                    )}
                {walkIn &&
                    Object.values(form.errors).map((err, i) => (
                        <p
                            key={i}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {err}
                        </p>
                    ))}
                <SaveBar
                    processing={form.processing}
                    disabled={
                        !writable ||
                        (walkIn &&
                            (!props.sources.length ||
                                form.data.arrival_date !== today))
                    }
                    label={
                        walkIn ? 'Create and check in' : 'Create reservation'
                    }
                    onCancel={() => window.history.back()}
                />
            </form>
        </div>
    );
}
