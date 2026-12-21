import { Pick } from '@/components/app/pick';
import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { show, update } from '@/routes/settings/rate-plans/package';
import {
    Rows,
    LegFields,
    PriceFields,
    type Leg,
    type Price,
    type Item,
} from './package-fields';
type Inclusion = {
    charge_item_id: number;
    meal_period_id: number | null;
    charging_unit: string;
    quantity: number;
    allocated_amount: string;
    starts_on: string;
    ends_on: string;
};
type Activity = {
    facility_id: number;
    facility_session_id: number | null;
    day_offset: number;
    is_default_selected: boolean;
};
type Plan = {
    fixed_nights: number | null;
    parent_rate_plan_id: number | null;
    package_unit: string;
    tour_facility_id: number | null;
    extra_adult_amount: string;
    extra_child_amount: string;
    single_supplement: string;
    single_supplement_percent: string | null;
    bed_single_supplement_percent: string | null;
    child_with_one_adult_pays_adult: boolean;
    drop_out_pricing: string | null;
};
type Data = {
    plan: Plan;
    prices: (Price & { child_amounts: Price['children'] })[];
    inclusions: Inclusion[];
    legs: Leg[];
    activities: Activity[];
    seller: Item;
    partners: Item[];
    ages: { id: number; label: string }[];
    rooms: Item[];
    items: Item[];
    meals: (Item & { active: boolean })[];
    facilities: (Item & {
        active: boolean;
        sessions: { id: number; starts_at: string; ends_at: string }[];
    })[];
};
const options = (...list: string[]) =>
    list.map((id) => ({ id, name: id.replaceAll('_', ' ') }));
const emptyPrice: Price = {
    room_type_id: null,
    arrival_from: '',
    arrival_to: '',
    min_pax: null,
    max_pax: null,
    min_guests: null,
    amount: '',
    children: [],
};
const emptyInclusion: Inclusion = {
    charge_item_id: 0,
    meal_period_id: null,
    charging_unit: 'per_stay',
    quantity: 1,
    allocated_amount: '',
    starts_on: 'arrival_day',
    ends_on: 'departure_day',
};
function fields<T extends object>(row: T, shape: T): T {
    return Object.fromEntries(
        Object.keys(shape).map((k) => [k, row[k as keyof T]]),
    ) as T;
}
export function PackageSetup({ code, id }: { code: string; id: number }) {
    const { send, pending, message } = useGuestRequest();
    const [data, setData] = useState<Data>();
    return (
        <Card id="inclusions" className="min-w-0 scroll-mt-20 p-4">
            {data ? (
                <Configure
                    code={code}
                    id={id}
                    data={data}
                    close={() => setData(undefined)}
                />
            ) : (
                <Button
                    variant="outline"
                    disabled={pending}
                    onClick={async () =>
                        setData(await send<Data>(show([code, id])))
                    }
                >
                    {pending ? 'Loading…' : 'Package and inclusions'}
                </Button>
            )}
            <p role="status">{message}</p>
        </Card>
    );
}
function Configure({
    code,
    id,
    data: d,
    close,
}: {
    code: string;
    id: number;
    data: Data;
    close: () => void;
}) {
    const flags = usePage().props.propertyFeatures;
    const {
        fixed_nights: nights,
        package_unit: unit,
        parent_rate_plan_id: parent,
        ...plan
    } = d.plan;
    const emptyLeg: Leg = {
        leg_property_id: d.seller.id,
        partner_rate_plan_id: null,
        third_party_name: null,
        default_nights: 1,
    };
    const emptyActivity: Activity = {
        facility_id: 0,
        facility_session_id: null,
        day_offset: 0,
        is_default_selected: true,
    };
    const initial = {
        ...plan,
        prices: d.prices.map((p) => ({
            ...fields<Price>(p, emptyPrice),
            arrival_from: p.arrival_from.slice(0, 10),
            arrival_to: p.arrival_to.slice(0, 10),
            children: p.child_amounts.map(
                ({ property_age_group_id, amount }) => ({
                    property_age_group_id,
                    amount,
                }),
            ),
        })),
        inclusions: d.inclusions.map((r) => fields(r, emptyInclusion)),
        activities: d.activities.map((r) => fields(r, emptyActivity)),
        legs: d.legs.map((r) => fields(r, emptyLeg)),
    };
    const f = useRefusableForm(initial);
    const facilities = d.facilities.filter((x) => x.active);
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                if (
                    !window.confirm(
                        'Save these rate plan changes? Removed rows will be replaced by this configuration.',
                    )
                )
                    return;
                f.transform((values) =>
                    Object.fromEntries(
                        Object.entries(values).filter(
                            ([key, v]) =>
                                JSON.stringify(v) !==
                                JSON.stringify(
                                    initial[key as keyof typeof initial],
                                ),
                        ),
                    ),
                );
                f.send(update([code, id]), close);
            }}
        >
            <fieldset disabled={f.processing} className="grid min-w-0 gap-6">
                <h2 className="text-xl font-semibold">
                    {nights === null
                        ? 'Inclusions'
                        : nights + ' nights · ' + unit.replaceAll('_', ' ')}
                </h2>
                {nights !== null && (
                    <>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {(
                                [
                                    'extra_adult_amount',
                                    'extra_child_amount',
                                    'single_supplement',
                                    'single_supplement_percent',
                                    'bed_single_supplement_percent',
                                ] as const
                            ).map((k) => (
                                <label key={k}>
                                    {k.replaceAll('_', ' ')}
                                    <Input
                                        inputMode="decimal"
                                        required={!k.endsWith('percent')}
                                        value={f.data[k] ?? ''}
                                        onChange={(e) =>
                                            f.setData(k, e.target.value)
                                        }
                                    />
                                </label>
                            ))}
                            <Pick
                                optional
                                label="Drop-out pricing"
                                options={options('keep_price', 'reprice')}
                                value={f.data.drop_out_pricing}
                                onChange={(v) =>
                                    f.setData('drop_out_pricing', v || null)
                                }
                            />
                            <label>
                                <input
                                    type="checkbox"
                                    checked={
                                        f.data.child_with_one_adult_pays_adult
                                    }
                                    onChange={(e) =>
                                        f.setData(
                                            'child_with_one_adult_pays_adult',
                                            e.target.checked,
                                        )
                                    }
                                />{' '}
                                Charge adult price for a child with one adult
                            </label>
                            {nights === 0 && flags?.facilities && (
                                <Pick
                                    optional
                                    label="Day tour facility"
                                    options={facilities}
                                    value={f.data.tour_facility_id}
                                    onChange={(v) =>
                                        f.setData(
                                            'tour_facility_id',
                                            Number(v) || null,
                                        )
                                    }
                                />
                            )}
                        </div>
                        {parent ? (
                            <p>Manage prices on the parent rate plan.</p>
                        ) : (
                            <Rows
                                title="Package prices"
                                initial={emptyPrice}
                                rows={f.data.prices}
                                change={(v) => f.setData('prices', v)}
                                fields={(row, change) => (
                                    <PriceFields
                                        {...{ row, change }}
                                        ages={d.ages}
                                        rooms={d.rooms}
                                        day={nights === 0}
                                        guest={unit === 'per_guest'}
                                    />
                                )}
                            />
                        )}
                        {nights > 0 && (
                            <>
                                <p>
                                    For linked stays, include the selling
                                    property and allocate all {nights} nights in
                                    travel order.
                                </p>
                                <Rows
                                    title="Itinerary"
                                    initial={emptyLeg}
                                    rows={f.data.legs}
                                    change={(v) => f.setData('legs', v)}
                                    fields={(row, change) => (
                                        <LegFields
                                            key={row.leg_property_id}
                                            {...{ row, change, code }}
                                            seller={d.seller}
                                            partners={d.partners}
                                        />
                                    )}
                                />
                            </>
                        )}
                    </>
                )}
                <Rows
                    title="Inclusions"
                    initial={emptyInclusion}
                    rows={f.data.inclusions}
                    change={(v) => f.setData('inclusions', v)}
                    fields={(r, set) => (
                        <>
                            <Pick
                                label="Charge item"
                                value={r.charge_item_id || ''}
                                options={[
                                    { id: '', name: 'Choose item' },
                                    ...d.items,
                                ]}
                                onChange={(v) =>
                                    set({ charge_item_id: Number(v) })
                                }
                            />
                            {flags?.meals && (
                                <Pick
                                    optional
                                    label="Meal period"
                                    value={r.meal_period_id}
                                    options={d.meals.filter((m) => m.active)}
                                    onChange={(v) =>
                                        set({
                                            meal_period_id: Number(v) || null,
                                        })
                                    }
                                />
                            )}
                            <Pick
                                label="Charge per"
                                options={options(
                                    'per_item',
                                    'per_stay',
                                    'per_guest',
                                    'per_night',
                                    'per_guest_night',
                                )}
                                value={r.charging_unit}
                                onChange={(v) => set({ charging_unit: v })}
                            />
                            <label>
                                Quantity
                                <Input
                                    required
                                    type="number"
                                    min="1"
                                    value={r.quantity || ''}
                                    onChange={(e) =>
                                        set({
                                            quantity: Number(e.target.value),
                                        })
                                    }
                                />
                            </label>
                            <label>
                                Allocated amount
                                <Input
                                    required
                                    inputMode="decimal"
                                    value={r.allocated_amount}
                                    onChange={(e) =>
                                        set({
                                            allocated_amount: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <Pick
                                label="Starts"
                                value={r.starts_on}
                                options={options(
                                    'arrival_day',
                                    'day_after_arrival',
                                )}
                                onChange={(v) => set({ starts_on: v })}
                            />
                            <Pick
                                label="Ends"
                                value={r.ends_on}
                                options={options(
                                    'departure_day',
                                    'night_before_departure',
                                )}
                                onChange={(v) => set({ ends_on: v })}
                            />
                        </>
                    )}
                />
                {flags?.facilities && (
                    <Rows
                        title="Activities"
                        initial={emptyActivity}
                        rows={f.data.activities}
                        change={(v) => f.setData('activities', v)}
                        fields={(r, set) => (
                            <>
                                <Pick
                                    label="Activity"
                                    value={r.facility_id || ''}
                                    options={[
                                        { id: '', name: 'Choose activity' },
                                        ...facilities,
                                    ]}
                                    onChange={(v) =>
                                        set({
                                            facility_id: Number(v),
                                            facility_session_id: null,
                                        })
                                    }
                                />
                                <Pick
                                    optional
                                    label="Session"
                                    value={r.facility_session_id}
                                    options={(
                                        facilities.find(
                                            (x) => x.id === r.facility_id,
                                        )?.sessions ?? []
                                    ).map((s) => ({
                                        id: s.id,
                                        name: s.starts_at + ' – ' + s.ends_at,
                                    }))}
                                    onChange={(v) =>
                                        set({
                                            facility_session_id:
                                                Number(v) || null,
                                        })
                                    }
                                />
                                <label>
                                    Days after arrival
                                    <Input
                                        type="number"
                                        required
                                        min={0}
                                        value={r.day_offset}
                                        onChange={(e) =>
                                            set({
                                                day_offset: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                </label>
                                <label>
                                    <input
                                        type="checkbox"
                                        checked={r.is_default_selected}
                                        onChange={(e) =>
                                            set({
                                                is_default_selected:
                                                    e.target.checked,
                                            })
                                        }
                                    />{' '}
                                    Selected by default
                                </label>
                            </>
                        )}
                    />
                )}
                <p role="alert">
                    {f.refusal ||
                        Object.entries(f.errors)
                            .map(([k, v]) => k + ' · ' + v)
                            .join(' ')}
                </p>
                <Button disabled={!f.isDirty}>Save configuration</Button>
                <Button
                    variant="outline"
                    type="button"
                    onClick={() => {
                        if (!f.isDirty || window.confirm('Discard changes?'))
                            close();
                    }}
                >
                    Close
                </Button>
            </fieldset>
        </form>
    );
}
