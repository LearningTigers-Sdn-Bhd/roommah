import { Button } from '@/components/ui/button';
import { stayProblem } from './bulk-changes';
import { Input } from '@/components/ui/input';
import { EnumSelect } from '@/components/app/enum-select';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Command,
    CommandInput,
    CommandList,
    CommandItem,
    CommandEmpty,
} from '@/components/ui/command';
import { ChevronDown, Check } from 'lucide-react';

export function BulkPicker({
    label,
    items,
    ids,
    onToggle,
}: {
    label: string;
    items: { id: number; name: string }[];
    ids: number[];
    onToggle: (id: number, on: boolean) => void;
}) {
    const selected = items.filter((i) => ids.includes(i.id));
    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    className="min-w-0 justify-between"
                >
                    <span className="truncate">
                        {label} ·{' '}
                        {selected.length === 1
                            ? selected[0].name
                            : selected.length}
                    </span>
                    <ChevronDown />
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-72 p-0" align="start">
                <Command>
                    <CommandInput placeholder={'Find ' + label.toLowerCase()} />
                    <CommandList>
                        <CommandEmpty>No matches</CommandEmpty>
                        {items.map((i) => (
                            <CommandItem
                                key={i.id}
                                value={i.name + ' ' + i.id}
                                onSelect={() =>
                                    onToggle(i.id, !ids.includes(i.id))
                                }
                            >
                                {i.name}
                                {ids.includes(i.id) && (
                                    <Check className="ml-auto text-primary" />
                                )}
                            </CommandItem>
                        ))}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}

export type Rules = Record<string, string>;
export function restrictions(rules: Rules, hourly: boolean) {
    const result: Record<string, boolean | number | null> = {};
    for (const [key, value] of Object.entries(rules)) {
        if (
            (hourly && key !== 'stop_sell') ||
            !value ||
            value === 'set' ||
            value === 'keep'
        )
            continue;
        result[key] =
            value === 'clear'
                ? null
                : value === 'on'
                  ? true
                  : value === 'off'
                    ? false
                    : Number(value);
    }
    return result;
}
export function BulkRestrictions({
    rules,
    hourly,
    onChange,
}: {
    rules: Rules;
    hourly: boolean;
    onChange: (rules: Rules) => void;
}) {
    const problem = stayProblem(rules);
    const set = (key: string, v: string) => onChange({ ...rules, [key]: v });
    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h3 className="font-semibold">Restrictions</h3>
            <p className="text-xs text-muted-foreground">
                Changes apply to every date in the range, including unchecked
                weekdays.
            </p>
            <div className="grid gap-3 sm:grid-cols-3">
                {Object.entries(
                    hourly
                        ? { stop_sell: 'Stop sell' }
                        : {
                              stop_sell: 'Stop sell',
                              closed_to_arrival: 'No arrivals',
                              closed_to_departure: 'No departures',
                          },
                ).map(([key, label]) => (
                    <div key={key}>
                        {label}
                        <EnumSelect
                            aria-label={label}
                            options={[
                                { value: 'keep', label: 'Keep existing' },
                                { value: 'on', label: 'On' },
                                { value: 'off', label: 'Off' },
                            ]}
                            value={rules[key] || 'keep'}
                            onValueChange={(v) => set(key, v)}
                        />
                    </div>
                ))}
                {!hourly &&
                    Object.entries({
                        min_stay: 'Minimum nights',
                        max_stay: 'Maximum nights',
                    }).map(([key, label]) => (
                        <div key={key}>
                            {label}
                            <EnumSelect
                                aria-label={label + ' rule'}
                                value={
                                    !rules[key]
                                        ? 'keep'
                                        : rules[key] === 'clear'
                                          ? 'clear'
                                          : 'set'
                                }
                                options={[
                                    { value: 'keep', label: 'Keep existing' },
                                    { value: 'set', label: 'Set nights' },
                                    { value: 'clear', label: 'Clear limit' },
                                ]}
                                onValueChange={(v) =>
                                    set(
                                        key,
                                        v === 'keep'
                                            ? ''
                                            : v === 'set'
                                              ? 'set'
                                              : 'clear',
                                    )
                                }
                            />
                            {rules[key] && rules[key] !== 'clear' && (
                                <Input
                                    className="mt-2"
                                    aria-label={label}
                                    type="number"
                                    min={1}
                                    max={365}
                                    step={1}
                                    inputMode="numeric"
                                    placeholder="1–365 nights"
                                    value={
                                        rules[key] === 'set' ? '' : rules[key]
                                    }
                                    onChange={(e) =>
                                        set(key, e.currentTarget.value || 'set')
                                    }
                                    aria-invalid={problem?.key === key}
                                    aria-describedby={
                                        problem?.key === key
                                            ? key + '-error'
                                            : undefined
                                    }
                                />
                            )}
                            {problem?.key === key && (
                                <p
                                    id={key + '-error'}
                                    role="alert"
                                    className="mt-1 text-xs text-destructive"
                                >
                                    {problem.message}
                                </p>
                            )}
                        </div>
                    ))}
            </div>
        </section>
    );
}
