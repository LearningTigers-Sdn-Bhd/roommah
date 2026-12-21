import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { EnumSelect } from '@/components/app/enum-select';
import { MoneyInput } from '@/components/app/money-input';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { preview } from '@/actions/App/Http/Controllers/Rates/RateBulkController';
import type { BulkPlan } from './bulk-plan-prices';
import type { Draft, Saved } from './bulk-changes';

export function BulkShortcuts({
    plans,
    groups,
    property,
    from,
    to,
    currency,
    decimals,
    everyDay,
    onBusy,
    onFill,
}: {
    plans: BulkPlan[];
    groups: number[][];
    property: string;
    from: string;
    to: string;
    currency: string;
    decimals: number;
    everyDay: boolean;
    onBusy: (busy: boolean) => void;
    onFill: (draft: Draft) => void;
}) {
    const [mode, setMode] = useState('price');
    const [direction, setDirection] = useState('more');
    const [value, setValue] = useState('');
    const [first, setFirst] = useState('');
    const [cap, setCap] = useState('');
    const [result, setResult] = useState('');
    const { send, pending, message } = useGuestRequest();
    const hourly = plans.find((p) => p.pricingBasis === 'day_use');
    const blocked = everyDay && !hourly && mode !== 'price';
    const keys = plans
        .filter((p) => !p.derived && p.pricingBasis !== 'package')
        .flatMap((p) => p.roomTypes.map((r) => p.id + '|' + r.id));
    if (!keys.length) return null;
    async function fill() {
        setResult('');
        const draft: Draft = {};
        let skipped = 0;
        if (hourly) {
            const response = await send<{ hours: Record<number, string> }>(
                preview(property),
                {
                    mode: 'hours',
                    start: hourly.dayUseMinHours ?? 1,
                    end: hourly.dayUseMaxHours ?? hourly.dayUseMinHours ?? 1,
                    unit: mode === 'price' ? 'amount' : mode,
                    first,
                    cap,
                    direction,
                    value,
                    from,
                    to,
                },
            );
            if (!response) return;
            for (const key of keys)
                for (const day of groups.flat())
                    for (const [h, price] of Object.entries(response.hours))
                        draft[key + ':h' + h + ':' + day] = price;
        } else {
            const prices =
                mode === 'price'
                    ? null
                    : await send<{ adjusted: Saved }>(preview(property), {
                          mode,
                          direction,
                          value,
                          from,
                          to,
                      });
            if (prices === undefined) return;
            for (const key of keys)
                for (const group of groups) {
                    const amount = prices
                        ? prices.adjusted[key]?.[group[0]]
                        : value;
                    if (!amount) {
                        skipped += group.length;
                        continue;
                    }
                    for (const day of group)
                        draft[key + ':base:' + day] = amount;
                }
        }
        onFill(draft);
        setResult(
            Object.keys(draft).length +
                ' weekday prices filled.' +
                (skipped
                    ? ' ' + skipped + ' skipped because no price was saved.'
                    : ''),
        );
    }
    const input = (
        label: string,
        v: string,
        change: (v: string) => void,
        unit = currency,
    ) => (
        <div className="w-36">
            <MoneyInput
                aria-label={label}
                placeholder={label}
                currency={unit}
                decimals={decimals}
                value={v}
                onValueChange={change}
            />
        </div>
    );
    return (
        <div className="space-y-2 rounded-xl bg-primary/5 p-3">
            <div className="flex flex-wrap items-center gap-2">
                <strong>
                    {hourly ? 'Per extra hour' : 'Fill base prices'}
                </strong>
                {hourly && input('First block', first, setFirst)}
                <EnumSelect
                    aria-label="Adjustment type"
                    className="w-auto"
                    value={mode}
                    onValueChange={setMode}
                    options={[
                        {
                            value: 'price',
                            label: hourly ? 'Amount' : 'Set price',
                        },
                        ...(!hourly
                            ? [{ value: 'amount', label: 'Adjust amount' }]
                            : []),
                        { value: 'percent', label: 'Percentage' },
                    ]}
                />
                {(hourly || mode !== 'price') && (
                    <EnumSelect
                        aria-label="Direction"
                        className="w-auto"
                        value={direction}
                        onValueChange={setDirection}
                        options={[
                            { value: 'more', label: 'Increase' },
                            { value: 'less', label: 'Decrease' },
                        ]}
                    />
                )}
                {input(
                    'Value',
                    value,
                    setValue,
                    mode === 'percent' ? '%' : currency,
                )}
                {hourly && input('Cap (optional)', cap, setCap)}
                <Button
                    type="button"
                    variant="outline"
                    disabled={
                        blocked ||
                        pending ||
                        !value ||
                        (!!hourly && !first) ||
                        !groups.length
                    }
                    onClick={() => {
                        onBusy(true);
                        void fill().finally(() => onBusy(false));
                    }}
                >
                    {pending ? 'Calculating…' : 'Apply to draft'}
                </Button>
            </div>
            <p className="text-xs text-muted-foreground">
                {blocked
                    ? 'Choose Weekday / weekend or Each weekday to adjust saved prices.'
                    : hourly
                      ? 'Start at the shortest stay and apply the change for each extra hour.'
                      : 'Adjustments use the first saved price for the first day listed in each column. Missing prices are skipped. Select individual days for separate adjustments.'}
            </p>
            {(message || result) && <p role="status">{message || result}</p>}
        </div>
    );
}
