import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Pick } from '@/features/transportation/setup';
import { useGuestRequest } from '@/hooks/use-guest-request';
import api from '@/routes/packages';
import { ages } from './package-sale';
export function PackageStay({ id, arrival }: { id: number; arrival: string }) {
    const code = usePage().props.currentProperty!.code;
    const { send, message, pending } = useGuestRequest();
    const [date, setDate] = useState(arrival);
    async function change(cancel: boolean) {
        if (
            !window.confirm(
                cancel
                    ? 'Cancel all units for this property stay?'
                    : 'Move all units to ' + date + '?',
            )
        )
            return;
        if (
            await send(
                cancel ? api.cancel([code, id]) : api.dates([code, id]),
                cancel ? {} : { arrival: date },
            )
        )
            router.reload();
    }
    return (
        <Card className="p-4">
            <details>
                <summary className="cursor-pointer font-semibold">
                    Package stay
                </summary>
                <p className="my-3">
                    Changes apply to this property. Check linked properties
                    separately.
                </p>
                <fieldset
                    disabled={pending}
                    className="flex flex-wrap items-end gap-3"
                >
                    <label>
                        Arrival
                        <Input
                            type="date"
                            value={date}
                            onChange={(e) => setDate(e.target.value)}
                        />
                    </label>
                    <Button
                        disabled={!date || date === arrival}
                        onClick={() => change(false)}
                    >
                        Move stay
                    </Button>
                    <Button variant="destructive" onClick={() => change(true)}>
                        Cancel stay
                    </Button>
                </fieldset>
                <p role="status">{message}</p>
            </details>
        </Card>
    );
}
export function Tour({
    owner,
    saved,
}: {
    owner: { reservation_id: number } | { event_id: number };
    saved?: () => void;
}) {
    const {
        currentProperty,
        propertyFeatures,
        businessDate,
        propertyCurrency,
    } = usePage().props;
    const { send, message, pending, setMessage } = useGuestRequest();
    const [plans, setPlans] = useState<{ id: number; name: string }[]>();
    const [id, setId] = useState('');
    if (!propertyFeatures?.packages || !propertyFeatures.facilities)
        return null;
    const code = currentProperty!.code;
    return (
        <Card className="min-w-0 p-4">
            <details>
                <summary className="cursor-pointer font-semibold">
                    Book a day tour
                </summary>
                <form
                    onSubmit={async (e) => {
                        e.preventDefault();
                        if (
                            !window.confirm(
                                'Book the tour at the current server price? This tour has no advance quote.',
                            )
                        )
                            return;
                        const form = e.currentTarget;
                        const { children, ...values } = Object.fromEntries(
                            new FormData(form),
                        );
                        const result = await send<{ amount: string }>(
                            api.tour(code),
                            {
                                ...owner,
                                ...values,
                                rate_plan_id: id,
                                child_ages: ages(
                                    typeof children === 'string'
                                        ? children
                                        : '',
                                ),
                            },
                        );
                        if (result) {
                            setId('');
                            form.reset();
                            setMessage(
                                'Tour booked · ' +
                                    propertyCurrency +
                                    ' ' +
                                    result.amount,
                            );
                            saved?.();
                            router.reload();
                        }
                    }}
                >
                    <fieldset
                        disabled={pending}
                        className="mt-4 grid min-w-0 items-end gap-3 sm:grid-cols-2"
                    >
                        {!plans ? (
                            <Button
                                type="button"
                                onClick={async () =>
                                    setPlans(
                                        (
                                            await send<{
                                                plans: {
                                                    id: number;
                                                    name: string;
                                                }[];
                                            }>(
                                                'reservation_id' in owner
                                                    ? api.reservationTours([
                                                          code,
                                                          owner.reservation_id,
                                                      ])
                                                    : api.eventTours([
                                                          code,
                                                          owner.event_id,
                                                      ]),
                                            )
                                        )?.plans,
                                    )
                                }
                            >
                                Find day tours
                            </Button>
                        ) : !plans.length ? (
                            'No day tours available.'
                        ) : (
                            <>
                                <Pick
                                    label="Tour"
                                    value={id}
                                    options={[
                                        { id: '', name: 'Choose tour' },
                                        ...plans,
                                    ]}
                                    onChange={setId}
                                />
                                <label>
                                    Date
                                    <Input
                                        name="booking_date"
                                        type="date"
                                        defaultValue={businessDate ?? ''}
                                        required
                                    />
                                </label>
                                <label>
                                    Start
                                    <Input
                                        name="starts_at"
                                        type="time"
                                        required
                                    />
                                </label>
                                <label>
                                    End
                                    <Input
                                        name="ends_at"
                                        type="time"
                                        required
                                    />
                                </label>
                                <label>
                                    Adults
                                    <Input
                                        name="adults"
                                        type="number"
                                        min={1}
                                        required
                                    />
                                </label>
                                <label>
                                    Child ages, comma separated
                                    <Input name="children" />
                                </label>
                                <Button disabled={!id}>
                                    Book at current price
                                </Button>
                            </>
                        )}
                    </fieldset>
                </form>
                <p role="status">{pending ? 'Working…' : message}</p>
            </details>
        </Card>
    );
}
