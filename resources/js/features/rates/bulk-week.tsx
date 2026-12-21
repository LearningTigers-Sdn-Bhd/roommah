import { Checkbox } from '@/components/ui/checkbox';
import { EnumSelect } from '@/components/app/enum-select';
import { names, week } from './bulk-changes';
export function BulkWeek({
    view,
    split,
    weekend,
    days,
    setView,
    setDays,
    setSplit,
}: {
    view: string;
    split: number[];
    weekend: number[];
    days: number[];
    setView: (v: string) => void;
    setDays: (d: number[]) => void;
    setSplit: (d: number[]) => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            <EnumSelect
                aria-label="Pricing view"
                className="w-auto"
                value={view}
                onValueChange={setView}
                options={[
                    {
                        value: 'all',
                        label: 'Every day',
                    },
                    {
                        value: 'split',
                        label: 'Weekday / weekend',
                    },
                    {
                        value: 'daily',
                        label: 'Each weekday',
                    },
                ]}
            />
            {view === 'split' && (
                <EnumSelect
                    aria-label="Weekend"
                    className="w-auto"
                    value={split.join(',')}
                    onValueChange={(v) => setSplit(v.split(',').map(Number))}
                    options={[
                        ...new Set([weekend.join(','), '5,6', '6,7']),
                    ].map((value) => ({
                        value,
                        label:
                            'Weekend · ' +
                            value
                                .split(',')
                                .map((d) => names[Number(d)])
                                .join(' / '),
                    }))}
                />
            )}
            {week.map((d) => (
                <label key={d} className="flex items-center gap-1.5 text-xs">
                    <Checkbox
                        checked={days.includes(d)}
                        onCheckedChange={(v) =>
                            setDays(
                                week.filter((i) =>
                                    i === d ? v : days.includes(i),
                                ),
                            )
                        }
                    />
                    {names[d]}
                </label>
            ))}
        </div>
    );
}
