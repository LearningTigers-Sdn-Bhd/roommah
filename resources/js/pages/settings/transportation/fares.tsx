import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import { Setup } from '@/features/transportation/setup';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/settings/transportation/fares';
type Price = {
    property_age_group_id: number;
    pricing: string;
    value: string | null;
};
type Fare = {
    id: number;
    name: string;
    chargingUnit: string;
    price: string | null;
    active: boolean;
    usedByRoutes: number;
    code: string;
    allowOverride: boolean;
    taxIds: number[];
    childPrices: Price[];
};
type Options = {
    taxOptions: { id: number; name: string; enabled: boolean }[];
    ageGroups: { id: number; label: string }[];
};
function Edit({ row, taxOptions, ageGroups }: Options & { row?: Fare }) {
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        name: row?.name ?? '',
        code: row?.code ?? '',
        default_amount: row?.price ?? '',
        charging_unit: row?.chargingUnit ?? 'per_guest',
        allow_override: row?.allowOverride ?? true,
        active: row?.active ?? true,
        tax_ids: row?.taxIds ?? [],
        child_prices: row?.childPrices ?? [],
    });
    function price(id: number, pricing: string, value: string | null) {
        const rest = f.data.child_prices.filter(
            (p) => p.property_age_group_id !== id,
        );
        f.setData(
            'child_prices',
            pricing
                ? [...rest, { property_age_group_id: id, pricing, value }]
                : rest,
        );
    }
    return (
        <Editor
            title={
                row
                    ? row.name +
                      ' · ' +
                      (row.price ?? 'No price') +
                      ' · ' +
                      row.usedByRoutes +
                      ' active routes' +
                      (row.active ? '' : ' · Inactive')
                    : 'Add fare'
            }
            save={() => {
                if (!row || window.confirm('Save changes to this fare?'))
                    f.send(row ? update([code, row.id]) : store(code), () => {
                        if (!row) f.reset();
                    });
            }}
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
        >
            <label>
                Name
                <Input
                    required
                    value={f.data.name}
                    onChange={(e) => f.setData('name', e.target.value)}
                />
            </label>
            <label>
                Transaction code
                <Input
                    required
                    value={f.data.code}
                    onChange={(e) => f.setData('code', e.target.value)}
                />
            </label>
            <label>
                Amount
                <Input
                    inputMode="decimal"
                    required
                    value={f.data.default_amount}
                    onChange={(e) =>
                        f.setData('default_amount', e.target.value)
                    }
                />
            </label>
            <Pick
                label="Charge"
                options={[
                    { id: 'per_guest', name: 'Per guest' },
                    { id: 'per_item', name: 'Per trip' },
                ]}
                value={f.data.charging_unit}
                onChange={(v) => f.setData('charging_unit', v)}
            />
            <label>
                <input
                    type="checkbox"
                    checked={f.data.active}
                    onChange={(e) => f.setData('active', e.target.checked)}
                />{' '}
                Active
            </label>
            <label>
                <input
                    type="checkbox"
                    checked={f.data.allow_override}
                    onChange={(e) =>
                        f.setData('allow_override', e.target.checked)
                    }
                />{' '}
                Allow price override
            </label>
            {taxOptions.map((t) => (
                <label key={t.id}>
                    <input
                        type="checkbox"
                        disabled={!t.enabled && !f.data.tax_ids.includes(t.id)}
                        checked={f.data.tax_ids.includes(t.id)}
                        onChange={(e) =>
                            f.setData(
                                'tax_ids',
                                e.target.checked
                                    ? [...f.data.tax_ids, t.id]
                                    : f.data.tax_ids.filter(
                                          (id) => id !== t.id,
                                      ),
                            )
                        }
                    />{' '}
                    Tax · {t.name}
                </label>
            ))}
            {f.data.charging_unit === 'per_guest' &&
                ageGroups.map((g) => {
                    const p = f.data.child_prices.find(
                        (x) => x.property_age_group_id === g.id,
                    );
                    return (
                        <div key={g.id} className="grid gap-2">
                            <Pick
                                optional
                                label={g.label + ' pricing'}
                                value={p?.pricing ?? ''}
                                options={['free', 'fixed', 'percent'].map(
                                    (id) => ({ id, name: id }),
                                )}
                                onChange={(v) => price(g.id, v, null)}
                            />
                            {p && p.pricing !== 'free' && (
                                <label>
                                    {p.pricing === 'fixed'
                                        ? 'Amount'
                                        : 'Percent'}
                                    <Input
                                        inputMode="decimal"
                                        required
                                        value={p.value ?? ''}
                                        onChange={(e) =>
                                            price(
                                                g.id,
                                                p.pricing,
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            )}
                        </div>
                    );
                })}
        </Editor>
    );
}
export default function Fares({
    fares,
    ...options
}: Options & { fares: Fare[] }) {
    return (
        <Setup title="Transport fares">
            <Edit {...options} />
            {!fares.length && 'No fares yet.'}
            {fares.map((row) => (
                <Edit {...options} row={row} key={row.id} />
            ))}
        </Setup>
    );
}
