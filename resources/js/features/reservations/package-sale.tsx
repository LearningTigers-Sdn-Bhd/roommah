import { usePage, router } from '@inertiajs/react';
import { useState } from 'react';
import { GuestPicker, type PickedGuest } from '@/components/app/guest-picker';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Pick } from '@/features/transportation/setup';
import { useGuestRequest } from '@/hooks/use-guest-request';
import api from '@/routes/packages';
import { show } from '@/routes/reservations';
type Item = { id: number; name: string };
type Options = {
    rooms: Item[];
    legs: { id: number | null; nights: number; name: string; rooms?: Item[] }[];
    activities: (Item & { day: number; selected: boolean })[];
};
type Room = {
    room_type_id: number;
    adults: number;
    ages: string;
    partner_rooms: Record<number, number>;
};
const empty: Room = { room_type_id: 0, adults: 1, ages: '', partner_rooms: {} };
export function ages(text: string) {
    return text.trim() ? text.split(',').map((s) => s.trim()) : [];
}
export function PackageSale({ code }: { code: string }) {
    const { businessDate, propertyCurrency } = usePage().props;
    const { send, message, pending, setMessage } = useGuestRequest();
    const [plans, setPlans] = useState<(Item & { fixed_nights: number })[]>();
    const [id, choose] = useState(0);
    const [options, setOptions] = useState<Options>();
    const [arrival, setArrival] = useState(businessDate ?? '');
    const [guest, setGuest] = useState<PickedGuest | null>(null);
    const [rooms, setRooms] = useState([empty]);
    const [selected, setSelected] = useState<number[]>([]);
    const [quote, setQuote] = useState<{ total: string; amounts: string[] }>();
    const [sold, setSold] = useState(false);
    function patch(i: number, p: Partial<Room>) {
        setRooms((old) =>
            old.map((room, j) => (i === j ? { ...room, ...p } : room)),
        );
    }
    async function submit() {
        if (!guest || !options) return;
        const payload = {
            rate_plan_id: id,
            arrival,
            guest_id: guest.id,
            rooms: rooms.map(({ ages: text, ...r }) => ({
                ...r,
                child_ages: ages(text),
            })),
            activity_ids: selected,
        };
        if (!quote) {
            setQuote(
                await send<{ total: string; amounts: string[] }>(
                    api.quote(code),
                    payload,
                ),
            );
            return;
        }
        if (
            !window.confirm(
                'Book this package for ' +
                    propertyCurrency +
                    ' ' +
                    quote.total +
                    '?',
            )
        )
            return;
        const result = await send<{ reservation_id: number }>(
            api.store(code),
            payload,
        );
        if (result) {
            setSold(true);
            router.visit(show([code, result.reservation_id]));
        } else setQuote(undefined);
    }
    return (
        <Card className="min-w-0 p-4">
            <details>
                <summary className="cursor-pointer font-semibold">
                    Sell an overnight package
                </summary>
                <form
                    className="mt-4"
                    onChange={() => setQuote(undefined)}
                    onSubmit={(e) => {
                        e.preventDefault();
                        void submit();
                    }}
                >
                    <fieldset
                        disabled={pending || sold}
                        className="grid min-w-0 gap-4"
                    >
                        {!plans ? (
                            <Button
                                type="button"
                                onClick={async () =>
                                    setPlans(
                                        (
                                            await send<{
                                                plans: (Item & {
                                                    fixed_nights: number;
                                                })[];
                                            }>(api.plans(code))
                                        )?.plans,
                                    )
                                }
                            >
                                Find packages
                            </Button>
                        ) : !plans.length ? (
                            'No active overnight packages.'
                        ) : (
                            <Pick
                                label="Package"
                                options={[
                                    { id: '', name: 'Choose package' },
                                    ...plans.map((p) => ({
                                        id: p.id,
                                        name:
                                            p.name +
                                            ' · ' +
                                            p.fixed_nights +
                                            ' nights',
                                    })),
                                ]}
                                value={id || ''}
                                onChange={async (v) => {
                                    choose(Number(v));
                                    setOptions(undefined);
                                    setRooms([empty]);
                                    if (!v) return;
                                    const data = await send<Options>(
                                        api.plan([code, Number(v)]),
                                    );
                                    setOptions(data);
                                    setSelected(
                                        data?.activities
                                            .filter((a) => a.selected)
                                            .map((a) => a.id) ?? [],
                                    );
                                }}
                            />
                        )}
                        {options && (
                            <>
                                <label>
                                    Arrival
                                    <Input
                                        type="date"
                                        required
                                        value={arrival}
                                        onChange={(e) =>
                                            setArrival(e.target.value)
                                        }
                                    />
                                </label>
                                <GuestPicker
                                    property={code}
                                    selected={guest}
                                    onSelect={(g) => {
                                        setGuest(g);
                                        setQuote(undefined);
                                    }}
                                    onClear={() => {
                                        setGuest(null);
                                        setQuote(undefined);
                                    }}
                                />
                                {options.legs.map((l, i) => (
                                    <p key={i}>
                                        {l.name} · {l.nights} nights
                                    </p>
                                ))}
                                {rooms.map((r, i) => (
                                    <div
                                        key={i}
                                        className="grid items-end gap-3 rounded-lg border p-4 sm:grid-cols-2"
                                    >
                                        <Pick
                                            label={'Room ' + (i + 1)}
                                            value={r.room_type_id || ''}
                                            options={[
                                                {
                                                    id: '',
                                                    name: 'Choose room type',
                                                },
                                                ...options.rooms,
                                            ]}
                                            onChange={(v) =>
                                                patch(i, {
                                                    room_type_id: Number(v),
                                                })
                                            }
                                        />
                                        {options.legs.map(
                                            (l) =>
                                                l.rooms &&
                                                l.id && (
                                                    <Pick
                                                        key={l.id}
                                                        label={l.name}
                                                        options={[
                                                            {
                                                                id: '',
                                                                name: 'Partner room type',
                                                            },
                                                            ...l.rooms,
                                                        ]}
                                                        value={
                                                            r.partner_rooms[
                                                                l.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(v) =>
                                                            patch(i, {
                                                                partner_rooms: {
                                                                    ...r.partner_rooms,
                                                                    [l.id!]:
                                                                        Number(
                                                                            v,
                                                                        ),
                                                                },
                                                            })
                                                        }
                                                    />
                                                ),
                                        )}
                                        <label>
                                            Adults
                                            <Input
                                                type="number"
                                                required
                                                min="1"
                                                max="99"
                                                value={r.adults || ''}
                                                onChange={(e) =>
                                                    patch(i, {
                                                        adults: Number(
                                                            e.target.value,
                                                        ),
                                                    })
                                                }
                                            />
                                        </label>
                                        <label>
                                            Child ages, comma separated
                                            <Input
                                                value={r.ages}
                                                onChange={(e) =>
                                                    patch(i, {
                                                        ages: e.target.value,
                                                    })
                                                }
                                            />
                                        </label>
                                        {rooms.length > 1 && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => {
                                                    setRooms(
                                                        rooms.filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    );
                                                    setQuote(undefined);
                                                }}
                                            >
                                                Remove room
                                            </Button>
                                        )}
                                        {quote && (
                                            <p>
                                                {propertyCurrency}{' '}
                                                {quote.amounts[i]}
                                            </p>
                                        )}
                                    </div>
                                ))}
                                <Button
                                    type="button"
                                    disabled={rooms.length >= 30}
                                    variant="outline"
                                    onClick={() => {
                                        setRooms([...rooms, empty]);
                                        setQuote(undefined);
                                    }}
                                >
                                    Add room
                                </Button>
                                {options.activities.map((a) => (
                                    <label key={a.id}>
                                        <input
                                            type="checkbox"
                                            checked={selected.includes(a.id)}
                                            onChange={(e) =>
                                                setSelected(
                                                    e.target.checked
                                                        ? [...selected, a.id]
                                                        : selected.filter(
                                                              (x) => x !== a.id,
                                                          ),
                                                )
                                            }
                                        />{' '}
                                        {a.name} · Arrival + {a.day} days
                                    </label>
                                ))}
                                {!options.rooms.length && (
                                    <p>
                                        No room types linked. Check the rate
                                        plan.
                                    </p>
                                )}
                                <Button
                                    disabled={!guest || !options.rooms.length}
                                >
                                    {quote
                                        ? 'Book package · ' +
                                          propertyCurrency +
                                          ' ' +
                                          quote.total
                                        : 'Get package quote'}
                                </Button>
                            </>
                        )}
                    </fieldset>
                    <p role="status">{pending ? 'Working…' : message}</p>
                    {plans && (
                        <Button
                            variant="outline"
                            type="button"
                            disabled={pending || sold}
                            onClick={() => {
                                setOptions(undefined);
                                setPlans(undefined);
                                choose(0);
                                setQuote(undefined);
                                setMessage('');
                            }}
                        >
                            Reset selection
                        </Button>
                    )}
                </form>
            </details>
        </Card>
    );
}
