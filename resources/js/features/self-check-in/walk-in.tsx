import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import InputError from '@/components/app/input-error';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { search, hold, status, release } from '@/routes/self-check-in/walk-in';
import { PaymentButton } from './payment-button';
import { GuestField } from './guest-field';
import { useGuestRequest } from '@/hooks/use-guest-request';
type Offer = {
    roomTypeId: number;
    ratePlanId: number;
    name: string;
    total: string;
    currency: string;
};
type Hold = {
    status: 'held' | 'paid' | 'expired' | 'confirmed';
    bookingCode?: string | null;
    expiresAt?: string;
};
export function WalkIn({ property }: { property: string }) {
    const { currencyDecimals } = usePage().props;
    const { send, pending, message, errors, setMessage } = useGuestRequest();
    const [offers, setOffers] = useState<Offer[]>();
    const [party, setParty] = useState<object>();
    const [held, setHeld] = useState<Hold>();
    async function check() {
        const result = await send<Hold>(status(property));
        if (result) {
            setHeld(result);
            setOffers(undefined);
        }
    }
    return (
        <Card className="p-5 sm:p-6">
            <details className="group">
                <summary className="cursor-pointer py-2 text-lg font-semibold">
                    Need a room tonight?
                </summary>
                <div className="mt-3 grid gap-4">
                    {(!held || held.status === 'expired') && (
                        <>
                            <p>
                                Choose a ready room for arrival today. A hold is
                                not a booking until payment is confirmed.
                            </p>
                            <form
                                onChange={() => setOffers(undefined)}
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    const form = new FormData(e.currentTarget);
                                    const { ages, ...data } =
                                        Object.fromEntries(form);
                                    const input = {
                                        ...data,
                                        child_ages:
                                            typeof ages === 'string' &&
                                            ages.trim()
                                                ? ages.trim().split(/[, ]+/)
                                                : [],
                                    };
                                    setParty(input);
                                    const result = await send<{
                                        offers: Offer[];
                                    }>(search(property), input);
                                    setOffers(result?.offers);
                                }}
                            >
                                <fieldset
                                    disabled={pending}
                                    className="grid min-w-0 gap-4"
                                >
                                    <div className="grid grid-cols-2 gap-3">
                                        <GuestField
                                            name="nights"
                                            label="Nights"
                                            type="number"
                                            required
                                            min={1}
                                            max={30}
                                            defaultValue={1}
                                            errors={errors}
                                        />
                                        <GuestField
                                            name="adults"
                                            label="Adults"
                                            type="number"
                                            required
                                            min={1}
                                            max={20}
                                            defaultValue={1}
                                            errors={errors}
                                        />
                                    </div>
                                    <GuestField
                                        name="ages"
                                        label="Children’s ages, separated by commas"
                                        errors={errors}
                                    />
                                    <GuestField
                                        name="nationality"
                                        label="Nationality"
                                        choices="countries"
                                        required
                                        errors={errors}
                                    />
                                    <Button>Find rooms</Button>
                                </fieldset>
                            </form>
                            {offers?.length === 0 && (
                                <p role="status">
                                    No ready rooms match. Try another length of
                                    stay or ask the front desk.
                                </p>
                            )}
                            {offers && offers.length > 0 && (
                                <form
                                    autoComplete="off"
                                    onSubmit={async (e) => {
                                        e.preventDefault();
                                        const { offer, ...data } =
                                            Object.fromEntries(
                                                new FormData(e.currentTarget),
                                            );
                                        const choice = offers[Number(offer)];
                                        const result = await send<{
                                            expiresAt: string;
                                        }>(hold(property), {
                                            ...party,
                                            ...data,
                                            room_type_id: choice.roomTypeId,
                                            rate_plan_id: choice.ratePlanId,
                                            total: choice.total,
                                        });
                                        if (result)
                                            setHeld({
                                                status: 'held',
                                                ...result,
                                            });
                                    }}
                                >
                                    <fieldset
                                        disabled={pending}
                                        className="grid min-w-0 gap-4"
                                    >
                                        <legend className="mb-3 font-semibold">
                                            Select your room · online total
                                        </legend>
                                        {offers.map((item, i) => (
                                            <label
                                                key={
                                                    item.roomTypeId +
                                                    ':' +
                                                    item.ratePlanId
                                                }
                                                className="flex flex-wrap items-center gap-2 rounded-lg border p-3"
                                            >
                                                <input
                                                    type="radio"
                                                    name="offer"
                                                    value={i}
                                                    required
                                                />
                                                {item.name}
                                                <span className="ml-auto">
                                                    <MoneyText
                                                        amount={item.total}
                                                        currency={item.currency}
                                                        decimals={
                                                            currencyDecimals!
                                                        }
                                                    />
                                                </span>
                                            </label>
                                        ))}
                                        <GuestField
                                            name="name"
                                            label="Full name"
                                            required
                                            errors={errors}
                                        />
                                        <GuestField
                                            name="email"
                                            label="Email"
                                            type="email"
                                            required
                                            errors={errors}
                                        />
                                        <GuestField
                                            name="phone"
                                            label="Phone"
                                            type="tel"
                                            required
                                            errors={errors}
                                        />
                                        <Button>Hold selected room</Button>
                                    </fieldset>
                                </form>
                            )}
                        </>
                    )}
                    {held?.status === 'expired' && (
                        <p role="status">
                            The hold has ended. Search again for current prices.
                        </p>
                    )}
                    {held?.status === 'held' && (
                        <>
                            <p>
                                Room held{' '}
                                {held.expiresAt && (
                                    <>
                                        until{' '}
                                        <DateText value={held.expiresAt} />
                                    </>
                                )}
                                . Complete payment before the hold expires.
                            </p>
                            <PaymentButton
                                disabled={pending}
                                walkIn
                                onPaid={() => {
                                    setHeld({ status: 'paid' });
                                    void check();
                                }}
                            />
                            <ConfirmButton
                                variant="outline"
                                title="Release this room?"
                                description="The room will be returned to inventory. Do not release a hold after submitting payment."
                                confirmLabel="Release room"
                                disabled={pending}
                                onConfirm={async () => {
                                    const result = await send<{
                                        released: boolean;
                                    }>(release(property));
                                    if (result?.released) {
                                        setHeld(undefined);
                                        setOffers(undefined);
                                    } else if (result)
                                        setMessage(
                                            'This hold cannot be released. Check the payment status.',
                                        );
                                }}
                            >
                                Release hold
                            </ConfirmButton>
                        </>
                    )}
                    {held?.status === 'paid' && (
                        <p role="status">
                            Waiting for booking confirmation. Check the status
                            again shortly.
                        </p>
                    )}
                    {held?.status === 'confirmed' && (
                        <p role="status">
                            Booking confirmed. Use code{' '}
                            <strong>{held.bookingCode}</strong> and your booking
                            email under Find my stay above.
                        </p>
                    )}
                    <Button
                        variant="outline"
                        disabled={pending}
                        onClick={check}
                    >
                        {pending
                            ? 'Please wait…'
                            : held
                              ? 'Refresh booking status'
                              : 'Resume a hold or check payment'}
                    </Button>
                    <InputError role="alert" message={message} />
                </div>
            </details>
        </Card>
    );
}
