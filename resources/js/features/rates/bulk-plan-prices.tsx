import { Button } from '@/components/ui/button';
import { MoneyInput } from '@/components/app/money-input';
import { names, priceRows, type Draft, type Saved } from './bulk-changes';
export type BulkPlan = {
    id: number;
    name: string;
    pricingBasis: string;
    derived: boolean;
    dayUseMinHours: number | null;
    dayUseMaxHours: number | null;
    roomTypes: { id: number; name: string; maxAdults: number }[];
};

export function BulkPlanPrices({
    plan,
    groups,
    saved,
    amounts,
    expanded,
    onToggle,
    onFill,
    currency,
    decimals,
}: {
    plan: BulkPlan;
    groups: number[][];
    saved: Saved;
    amounts: Draft;
    expanded: string[];
    onToggle: (id: string) => void;
    onFill: (changes: Draft) => void;
    currency: string;
    decimals: number;
}) {
    return (
        <section className="overflow-hidden rounded-xl border">
            <h3 className="bg-primary/5 px-4 py-2 font-semibold">
                {plan.name}
            </h3>
            {plan.derived || plan.pricingBasis === 'package' ? (
                <p className="p-4 text-muted-foreground">
                    {plan.derived
                        ? 'Prices follow the parent plan.'
                        : 'Set package prices in package settings.'}{' '}
                    You can edit restrictions below.
                </p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-xs text-muted-foreground">
                                <th className="sticky left-0 bg-background px-3 py-2">
                                    Room type
                                </th>
                                {groups.map((group) => (
                                    <th
                                        className="min-w-36 px-2"
                                        key={group[0]}
                                    >
                                        {group.length === 7
                                            ? 'Every day'
                                            : group
                                                  .map((d) => names[d])
                                                  .join(' · ')}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {plan.roomTypes.map((room) => {
                                const id = plan.id + '|' + room.id;
                                const rows = priceRows(plan, room.maxAdults);
                                function row({
                                    key,
                                    label,
                                }: (typeof rows)[number]) {
                                    const prefix = id + ':' + key + ':';
                                    return (
                                        <tr key={id + key} className="border-t">
                                            <th className="sticky left-0 z-10 min-w-32 bg-background px-3 py-2 font-medium">
                                                {room.name}
                                                <span className="block text-xs text-muted-foreground">
                                                    {label}
                                                </span>
                                            </th>
                                            {groups.map((days) => {
                                                const values = days.map(
                                                    (day) =>
                                                        amounts[prefix + day] ??
                                                        '',
                                                );
                                                const mixed =
                                                    new Set(values).size > 1;
                                                return (
                                                    <td
                                                        key={days[0]}
                                                        className="p-2"
                                                    >
                                                        <MoneyInput
                                                            aria-label={[
                                                                plan.name,
                                                                room.name,
                                                                label,
                                                                ...days.map(
                                                                    (d) =>
                                                                        names[
                                                                            d
                                                                        ],
                                                                ),
                                                            ].join(' ')}
                                                            currency={currency}
                                                            decimals={decimals}
                                                            value={
                                                                mixed
                                                                    ? ''
                                                                    : values[0]
                                                            }
                                                            placeholder={
                                                                mixed
                                                                    ? 'Mixed'
                                                                    : key ===
                                                                        'base'
                                                                      ? (saved[
                                                                            id
                                                                        ]?.[
                                                                            days[0]
                                                                        ] ??
                                                                        'Keep')
                                                                      : '—'
                                                            }
                                                            onValueChange={(
                                                                v,
                                                            ) =>
                                                                onFill(
                                                                    Object.fromEntries(
                                                                        days.map(
                                                                            (
                                                                                d,
                                                                            ) => [
                                                                                prefix +
                                                                                    d,
                                                                                v,
                                                                            ],
                                                                        ),
                                                                    ),
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    );
                                }
                                if (
                                    plan.pricingBasis === 'day_use' ||
                                    rows.length < 2
                                )
                                    return rows.map(row);
                                const open = expanded.includes(id);
                                const count = Object.entries(amounts).filter(
                                    ([key, v]) =>
                                        key.startsWith(id + ':a') && v,
                                ).length;
                                const action = !open
                                    ? 'Show adult prices'
                                    : plan.pricingBasis === 'per_room' && count
                                      ? 'Remove adult drafts'
                                      : 'Hide adult prices';
                                return [
                                    row(rows[0]),
                                    <tr key={id + 'toggle'}>
                                        <td className="sticky left-0 bg-background px-2 pb-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-xs text-primary"
                                                aria-expanded={open}
                                                aria-label={
                                                    action +
                                                    ' for ' +
                                                    room.name +
                                                    ' on ' +
                                                    plan.name
                                                }
                                                onClick={() => onToggle(id)}
                                            >
                                                {action}
                                                {count
                                                    ? ' (' + count + ')'
                                                    : ''}
                                            </Button>
                                        </td>
                                        <td colSpan={groups.length} />
                                    </tr>,
                                    ...(open ? rows.slice(1).map(row) : []),
                                ];
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
