import { SelectBox } from '@/components/app/select-box';
import { HttpResponseError } from '@inertiajs/core';
import { Head, http, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, quote, store } from '@/routes/portal/bookings';

type RatePlanOption = {
    id: number;
    name: string;
    room_types: { id: number; name: string }[];
};

type Props = {
    company: { id: number; name: string };
    ratePlans: RatePlanOption[];
    today: string;
    currency: string;
    canBook: boolean;
};

type QuoteResult = {
    total: string;
    lines: { line_total: string; available: number }[];
};

function nextDay(iso: string): string {
    const d = new Date(`${iso}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + 1);
    return d.toISOString().slice(0, 10);
}

export default function PortalBookingsCreate({
    company,
    ratePlans,
    today,
    currency,
    canBook,
}: Props) {
    const { currentProperty, errors } = usePage().props;
    const propertyCode = currentProperty?.code ?? '';
    const firstPlan = ratePlans[0];
    const [arrival, setArrival] = useState(today);
    const [departure, setDeparture] = useState(nextDay(today));
    const [ratePlanId, setRatePlanId] = useState(
        firstPlan ? String(firstPlan.id) : '',
    );
    const [roomTypeId, setRoomTypeId] = useState(
        firstPlan?.room_types[0]?.id ? String(firstPlan.room_types[0]?.id) : '',
    );
    const [adults, setAdults] = useState(1);
    const [externalRef, setExternalRef] = useState('');
    const [guestName, setGuestName] = useState('');
    const [guestEmail, setGuestEmail] = useState('');
    const [guestPhone, setGuestPhone] = useState('');

    const [quoting, setQuoting] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [quoteData, setQuoteData] = useState<QuoteResult | null>(null);
    const [quoteError, setQuoteError] = useState<string | null>(null);

    const selectedPlan = ratePlans.find((p) => String(p.id) === ratePlanId);

    async function fetchQuote() {
        if (!propertyCode || !ratePlanId || !roomTypeId) return;
        setQuoting(true);
        setQuoteError(null);
        setQuoteData(null);
        try {
            const response = await http.getClient().request({
                ...quote(propertyCode),
                data: {
                    arrival_date: arrival,
                    departure_date: departure,
                    lines: [
                        {
                            room_type_id: Number(roomTypeId),
                            rate_plan_id: Number(ratePlanId),
                            adults,
                            child_ages: [],
                            beds: 1,
                        },
                    ],
                },
                headers: { Accept: 'application/json' },
            });
            setQuoteData(JSON.parse(response.data));
        } catch (err) {
            const res = err instanceof HttpResponseError ? err.response : null;
            const parsed = res?.headers['content-type']?.includes(
                'application/json',
            )
                ? JSON.parse(res.data)
                : null;
            setQuoteError(
                parsed?.message ??
                    parsed?.refusal?.replaceAll('_', ' ') ??
                    'Unable to price these dates. Check availability and try again.',
            );
        } finally {
            setQuoting(false);
        }
    }

    function submitBooking(e: React.FormEvent) {
        e.preventDefault();
        if (!propertyCode || !quoteData || submitting || quoting) return;
        setSubmitting(true);
        router.post(
            store.url(propertyCode),
            {
                arrival_date: arrival,
                departure_date: departure,
                external_reference: externalRef.trim() || null,
                expected_total: quoteData.total,
                lines: [
                    {
                        room_type_id: Number(roomTypeId),
                        rate_plan_id: Number(ratePlanId),
                        adults,
                        child_ages: [],
                        beds: 1,
                        guests: [
                            {
                                full_name: guestName.trim(),
                                email: guestEmail.trim() || null,
                                phone: guestPhone.trim() || null,
                            },
                        ],
                    },
                ],
            },
            {
                // The price or the rooms may have changed, so the old quote cannot be confirmed again.
                onError: () => setQuoteData(null),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    const pageErrors = errors as Record<string, string>;

    return (
        <div className="mx-auto grid w-full max-w-3xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`New booking · ${company.name}`} />
            {propertyCode && (
                <div className="text-sm">
                    <Link href={index(propertyCode)} className="underline">
                        Back to bookings
                    </Link>
                </div>
            )}
            <PageHeader
                title="New corporate booking"
                description={`${company.name} · Request a live server quote before confirming.`}
            />

            {!canBook ? (
                <EmptyState
                    title="Booking is currently unavailable"
                    description="Your company account is not active for new bookings at this property."
                />
            ) : !ratePlans.length ? (
                <EmptyState
                    title="No contracted rate plans available"
                    description="Ask the property to enable at least one corporate rate plan for the portal."
                />
            ) : (
                <form
                    onSubmit={submitBooking}
                    className="grid gap-5 rounded-xl border p-5"
                >
                    {Object.entries(pageErrors)
                        .filter(
                            ([name]) =>
                                name === 'booking' ||
                                name === 'external_reference' ||
                                /^lines\.\d+\.(?!guests\.)/.test(name),
                        )
                        .map(([name, message]) => (
                            <InputError
                                key={name}
                                role="alert"
                                message={message}
                            />
                        ))}
                    <fieldset
                        className="grid min-w-0 gap-5"
                        disabled={quoting || submitting}
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="portal-arrival">
                                    Arrival date
                                </Label>
                                <Input
                                    id="portal-arrival"
                                    type="date"
                                    value={arrival}
                                    min={today}
                                    onChange={(e) => {
                                        setArrival(e.target.value);
                                        setQuoteData(null);
                                    }}
                                    required
                                />
                                <InputError message={pageErrors.arrival_date} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="portal-departure">
                                    Departure date
                                </Label>
                                <Input
                                    id="portal-departure"
                                    type="date"
                                    value={departure}
                                    min={arrival}
                                    onChange={(e) => {
                                        setDeparture(e.target.value);
                                        setQuoteData(null);
                                    }}
                                    required
                                />
                                <InputError
                                    message={pageErrors.departure_date}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="portal-rate-plan">
                                    Contracted rate plan
                                </Label>
                                <SelectBox
                                    id="portal-rate-plan"
                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                    value={ratePlanId}
                                    onChange={(e) => {
                                        const nextId = e.target.value;
                                        setRatePlanId(nextId);
                                        const plan = ratePlans.find(
                                            (p) => String(p.id) === nextId,
                                        );
                                        setRoomTypeId(
                                            plan?.room_types[0]?.id
                                                ? String(plan.room_types[0]?.id)
                                                : '',
                                        );
                                        setQuoteData(null);
                                    }}
                                >
                                    {ratePlans.map((plan) => (
                                        <option
                                            key={plan.id}
                                            value={String(plan.id)}
                                        >
                                            {plan.name}
                                        </option>
                                    ))}
                                </SelectBox>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="portal-room-type">
                                    Room type
                                </Label>
                                <SelectBox
                                    id="portal-room-type"
                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                    value={roomTypeId}
                                    onChange={(e) => {
                                        setRoomTypeId(e.target.value);
                                        setQuoteData(null);
                                    }}
                                >
                                    {(selectedPlan?.room_types ?? []).map(
                                        ({ id, name }) => (
                                            <option key={id} value={String(id)}>
                                                {name}
                                            </option>
                                        ),
                                    )}
                                </SelectBox>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="portal-adults">Adults</Label>
                                <Input
                                    id="portal-adults"
                                    type="number"
                                    min={1}
                                    max={20}
                                    value={adults}
                                    onChange={(e) => {
                                        setAdults(Number(e.target.value) || 1);
                                        setQuoteData(null);
                                    }}
                                    required
                                />
                            </div>
                        </div>
                    </fieldset>
                    <div className="flex flex-wrap items-center gap-3 border-y py-4">
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={quoting || submitting || !roomTypeId}
                            onClick={() => void fetchQuote()}
                        >
                            {quoting ? 'Checking price…' : 'Get live quote'}
                        </Button>
                        {quoteData && (
                            <p className="text-sm font-medium">
                                Server quote:{' '}
                                <MoneyText
                                    amount={quoteData.total}
                                    currency={currency}
                                    decimals={2}
                                />{' '}
                                ({quoteData.lines[0]?.available ?? 0} available)
                            </p>
                        )}
                        <InputError message={quoteError ?? undefined} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="portal-guest-name">
                                Guest full name
                            </Label>
                            <Input
                                id="portal-guest-name"
                                value={guestName}
                                onChange={(e) => setGuestName(e.target.value)}
                                maxLength={150}
                                required
                            />
                            <InputError
                                message={
                                    pageErrors['lines.0.guests.0.full_name']
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="portal-guest-email">
                                Guest email (optional)
                            </Label>
                            <Input
                                id="portal-guest-email"
                                type="email"
                                value={guestEmail}
                                onChange={(e) => setGuestEmail(e.target.value)}
                                maxLength={255}
                            />
                            <InputError
                                message={pageErrors['lines.0.guests.0.email']}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="portal-guest-phone">
                                Guest phone (optional)
                            </Label>
                            <Input
                                id="portal-guest-phone"
                                value={guestPhone}
                                onChange={(e) => setGuestPhone(e.target.value)}
                                maxLength={20}
                            />
                            <InputError
                                message={pageErrors['lines.0.guests.0.phone']}
                            />
                        </div>
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="portal-ext-ref">
                                PO / external reference (optional)
                            </Label>
                            <Input
                                id="portal-ext-ref"
                                value={externalRef}
                                onChange={(e) => setExternalRef(e.target.value)}
                                maxLength={100}
                            />
                        </div>
                    </div>

                    <div>
                        <Button
                            type="submit"
                            disabled={!quoteData || submitting}
                        >
                            {submitting
                                ? 'Confirming…'
                                : 'Confirm corporate booking'}
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}
