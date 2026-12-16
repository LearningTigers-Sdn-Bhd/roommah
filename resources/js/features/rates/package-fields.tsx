import { useState, useEffect } from 'react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Pick } from '@/features/transportation/setup';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { partner } from '@/routes/settings/rate-plans/package';
export type Item = { id: number; name: string };
export type Leg = {
    leg_property_id: number | null;
    partner_rate_plan_id: number | null;
    third_party_name: string | null;
    default_nights: number;
};
export type Price = {
    room_type_id: number | null;
    arrival_from: string;
    arrival_to: string;
    min_pax: number | null;
    max_pax: number | null;
    min_guests: number | null;
    amount: string;
    children: { property_age_group_id: number; amount: string }[];
};
export function LegFields({
    row,
    change,
    seller,
    partners,
    code,
}: {
    row: Leg;
    change: (p: Partial<Leg>) => void;
    seller: Item;
    partners: Item[];
    code: string;
}) {
    const { send, message, pending } = useGuestRequest();
    const [plans, setPlans] = useState<Item[]>([]);
    const id = row.leg_property_id;
    useEffect(() => {
        let current = true;
        if (id && id !== seller.id)
            void send<{ plans: Item[] }>(partner([code, id])).then((r) => {
                if (current) setPlans(r?.plans ?? []);
            });
        return () => {
            current = false;
        };
    }, [code, id, seller.id, send]);
    return (
        <>
            <Pick
                label="Lodge"
                value={id ?? 'external'}
                options={[
                    seller,
                    ...partners,
                    { id: 'external', name: 'Third party' },
                ]}
                onChange={(v) =>
                    change({
                        leg_property_id: v === 'external' ? null : Number(v),
                        partner_rate_plan_id: null,
                        third_party_name: null,
                    })
                }
            />
            {!id ? (
                <label>
                    Third party name
                    <Input
                        required
                        value={row.third_party_name ?? ''}
                        onChange={(e) =>
                            change({ third_party_name: e.target.value })
                        }
                    />
                </label>
            ) : (
                id !== seller.id && (
                    <>
                        <Pick
                            label="Partner complimentary plan"
                            value={row.partner_rate_plan_id ?? ''}
                            options={[
                                { id: '', name: 'Select plan' },
                                ...plans,
                            ]}
                            onChange={(v) =>
                                change({ partner_rate_plan_id: Number(v) })
                            }
                        />
                        <p role="status">
                            {pending
                                ? 'Loading…'
                                : message ||
                                  (!plans.length
                                      ? 'No accessible plans. Check your partner permissions.'
                                      : '')}
                        </p>
                    </>
                )
            )}
            <label>
                Nights
                <Input
                    required
                    type="number"
                    min={1}
                    max={30}
                    value={row.default_nights || ''}
                    onChange={(e) =>
                        change({ default_nights: Number(e.target.value) })
                    }
                />
            </label>
        </>
    );
}
export function PriceFields({
    row,
    change,
    rooms,
    ages,
    day,
    guest,
}: {
    row: Price;
    change: (p: Partial<Price>) => void;
    rooms: Item[];
    ages: { id: number; label: string }[];
    day: boolean;
    guest: boolean;
}) {
    return (
        <>
            {!day && (
                <Pick
                    label="Room type"
                    value={row.room_type_id ?? ''}
                    options={[{ id: '', name: 'Choose linked room' }, ...rooms]}
                    onChange={(v) => change({ room_type_id: Number(v) })}
                />
            )}
            <label>
                Arrival from
                <Input
                    required
                    type="date"
                    value={row.arrival_from}
                    onChange={(e) => change({ arrival_from: e.target.value })}
                />
            </label>
            <label>
                Arrival through
                <Input
                    required
                    type="date"
                    value={row.arrival_to}
                    onChange={(e) => change({ arrival_to: e.target.value })}
                />
            </label>
            <label>
                Price
                <Input
                    required
                    inputMode="decimal"
                    value={row.amount}
                    onChange={(e) => change({ amount: e.target.value })}
                />
            </label>
            {(['min_pax', 'max_pax', 'min_guests'] as const).map(
                (key) =>
                    (guest || key !== 'min_guests') && (
                        <label key={key}>
                            {key.replaceAll('_', ' ')}
                            <Input
                                type="number"
                                min="1"
                                max="99"
                                value={row[key] ?? ''}
                                onChange={(e) =>
                                    change({
                                        [key]: Number(e.target.value) || null,
                                    })
                                }
                            />
                        </label>
                    ),
            )}
            {guest &&
                ages.map((a) => {
                    const child = row.children.find(
                        (c) => c.property_age_group_id === a.id,
                    );
                    const rest = row.children.filter(
                        (c) => c.property_age_group_id !== a.id,
                    );
                    return (
                        <label key={a.id}>
                            {a.label} price override
                            <Input
                                inputMode="decimal"
                                value={child?.amount ?? ''}
                                onChange={(e) =>
                                    change({
                                        children: e.target.value
                                            ? [
                                                  ...rest,
                                                  {
                                                      property_age_group_id:
                                                          a.id,
                                                      amount: e.target.value,
                                                  },
                                              ]
                                            : rest,
                                    })
                                }
                            />
                        </label>
                    );
                })}
        </>
    );
}
export function Rows<T>({
    title,
    rows,
    change,
    initial,
    fields,
}: {
    title: string;
    rows: T[];
    change: (v: T[]) => void;
    initial: T;
    fields: (item: T, update: (p: Partial<T>) => void) => React.ReactNode;
}) {
    return (
        <section className="grid gap-3">
            <h3 className="font-semibold">{title}</h3>
            {rows.map((r, i) => (
                <div
                    key={i}
                    className="grid items-end gap-3 rounded-lg border p-3 sm:grid-cols-2"
                >
                    {fields(r, (p) =>
                        change(
                            rows.map((v, j) => (i === j ? { ...v, ...p } : v)),
                        ),
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            if (
                                window.confirm(
                                    'Remove this row from the draft?',
                                )
                            )
                                change(rows.filter((_, j) => i !== j));
                        }}
                    >
                        Remove
                    </Button>
                </div>
            ))}
            <Button
                variant="secondary"
                type="button"
                onClick={() => change([...rows, initial])}
            >
                Add to {title}
            </Button>
        </section>
    );
}
