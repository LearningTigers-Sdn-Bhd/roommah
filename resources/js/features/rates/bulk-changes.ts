import type { BulkPlan } from './bulk-plan-prices';
export const week = [1, 2, 3, 4, 5, 6, 7];
export const names = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
export type Saved = Record<string, Record<number, string | null>>;
export type Draft = Record<string, string>;
export function stayProblem(rules: Record<string, string>) {
    for (const key of ['min_stay', 'max_stay']) {
        const raw = rules[key];
        if (!raw || raw === 'clear' || raw === 'keep') continue;
        if (!/^\d+$/.test(raw) || Number(raw) < 1 || Number(raw) > 365)
            return {
                key,
                message: 'Enter a whole number from 1 to 365 nights.',
            };
    }
    if (Number(rules.max_stay) < Number(rules.min_stay) && rules.max_stay)
        return {
            key: 'max_stay',
            message: 'Maximum nights must equal or exceed minimum nights.',
        };
    return null;
}
export function toggleAdults(
    amounts: Draft,
    id: string,
    basis: string,
    open: boolean,
) {
    if (!open || basis !== 'per_room') return amounts;
    return Object.fromEntries(
        Object.entries(amounts).filter(([key]) => !key.startsWith(id + ':a')),
    );
}
export function columns(view: string, weekend: number[], days: number[]) {
    const groups =
        view === 'daily'
            ? week.map((d) => [d])
            : view === 'split'
              ? [week.filter((d) => !weekend.includes(d)), weekend]
              : [week];
    return groups
        .map((group) => group.filter((d) => days.includes(d)))
        .filter((group) => group.length);
}
// Move grouped drafts with their labels. Preserve individual values when a group is mixed.
export function remapWeekend(
    amounts: Draft,
    previous: number[],
    next: number[],
    days: number[],
) {
    const draft = { ...amounts };
    const prefixes = new Set(
        Object.keys(amounts).map((key) => key.slice(0, -1)),
    );
    for (const prefix of prefixes) {
        const groups = [
            days.filter((d) => !previous.includes(d)),
            days.filter((d) => previous.includes(d)),
        ];
        if (
            groups.some(
                (group) =>
                    !group.length ||
                    new Set(group.map((d) => amounts[prefix + d] ?? '')).size >
                        1,
            )
        )
            continue;
        for (const day of days)
            draft[prefix + day] =
                amounts[prefix + groups[next.includes(day) ? 1 : 0][0]] ?? '';
    }
    return draft;
}
export function priceRows(plan: BulkPlan, max: number) {
    if (plan.derived || plan.pricingBasis === 'package') return [];
    if (plan.pricingBasis === 'day_use') {
        const start = plan.dayUseMinHours ?? 1;
        return Array.from(
            { length: (plan.dayUseMaxHours ?? start) - start + 1 },
            (_, i) => ({ key: 'h' + (start + i), label: start + i + ' hours' }),
        );
    }
    const guest = plan.pricingBasis === 'per_guest';
    const first = guest ? 2 : 1;
    return [
        {
            key: 'base',
            label: guest
                ? '1 adult'
                : plan.pricingBasis === 'per_bed'
                  ? 'Price per bed'
                  : 'Base price',
        },
        ...Array.from(
            {
                length:
                    plan.pricingBasis === 'per_bed' || max < 2
                        ? 0
                        : max - first + 1,
            },
            (_, i) => ({
                key: 'a' + (first + i),
                label: first + i + (first + i === 1 ? ' adult' : ' adults'),
            }),
        ),
    ];
}
export function bulkChanges(
    selected: BulkPlan[],
    amounts: Draft,
    weekdays: number[],
    withRestrictions: boolean,
) {
    let missingPrice = '';
    const changes = selected
        .map((plan) => ({
            rate_plan_id: plan.id,
            room_types: plan.roomTypes
                .map((rt) => {
                    const rows = priceRows(plan, rt.maxAdults);
                    const days = weekdays.flatMap<{
                        weekday: number;
                        amount?: string;
                        occupancy?: { adults: number; amount: string }[];
                        hours?: { hours: number; amount: string }[];
                    }>((weekday) => {
                        const get = (key: string) =>
                            amounts[
                                plan.id +
                                    '|' +
                                    rt.id +
                                    ':' +
                                    key +
                                    ':' +
                                    weekday
                            ]?.trim();
                        const filled = rows.flatMap(({ key }) => {
                            const amount = get(key);
                            return amount && key !== 'base'
                                ? [{ n: Number(key.slice(1)), amount }]
                                : [];
                        });
                        if (plan.pricingBasis === 'day_use')
                            return filled.length
                                ? [
                                      {
                                          weekday,
                                          hours: filled.map(
                                              ({ n, amount }) => ({
                                                  hours: n,
                                                  amount,
                                              }),
                                          ),
                                      },
                                  ]
                                : [];
                        const amount = rows.length && get('base');
                        if (!amount && filled.length)
                            missingPrice =
                                'Enter a base price for ' +
                                rt.name +
                                ' on ' +
                                names[weekday] +
                                ' before adding adult prices.';
                        return amount
                            ? [
                                  {
                                      weekday,
                                      amount,
                                      occupancy: filled.map(
                                          ({ n, amount }) => ({
                                              adults: n,
                                              amount,
                                          }),
                                      ),
                                  },
                              ]
                            : [];
                    });
                    return { room_type_id: rt.id, days };
                })
                .filter((rt) => withRestrictions || rt.days.length),
        }))
        .filter((p) => p.room_types.length);
    return { changes, missingPrice };
}
