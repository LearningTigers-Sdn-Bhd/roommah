import { Editor } from '@/components/app/editor';
import { Pick, choices, type Choice } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { directory, type Kind, type Facility } from './directory';
export type Options = {
    kind: Kind;
    bookedByOptions: Choice[];
    rateBasisOptions: Record<string, Choice[]>;
    currency: string;
    taxOptions: { id: number; name: string; enabled: boolean }[];
};
export function FacilityEditor({
    kind,
    bookedByOptions,
    rateBasisOptions,
    taxOptions,
    currency,
    facility: r,
}: Options & { facility?: Facility }) {
    const api = directory(kind);
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        name: r?.name ?? '',
        description: r?.description ?? '',
        code: r?.code ?? '',
        booked_by: String(r?.bookedBy ?? 'item'),
        rate_basis: String(r?.rateBasis ?? 'each'),
        capacity: String(r?.capacity ?? 1),
        charge_by_hand: r?.defaultAmount === null,
        default_amount: r?.defaultAmount ?? '',
        private_amount: r?.privateAmount ?? '',
        needs_guide: r?.needsGuide ?? false,
        needs_boat: r?.needsBoat ?? false,
        tax_ids: r?.taxIds ?? [],
        active: r?.active ?? true,
    });
    return (
        <Editor
            title={r ? 'Configuration' : 'Add ' + kind}
            open={!!r}
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
            save={() => {
                if (!r || window.confirm('Save configuration changes?'))
                    f.send(r ? api.update([code, r.id]) : api.store(code));
            }}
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
                Description
                <Input
                    value={f.data.description}
                    onChange={(e) => f.setData('description', e.target.value)}
                />
            </label>
            <label>
                Capacity
                <Input
                    required
                    type="number"
                    min="1"
                    value={f.data.capacity}
                    onChange={(e) => f.setData('capacity', e.target.value)}
                />
            </label>
            <Pick
                label="Booked by"
                options={choices(bookedByOptions)}
                value={f.data.booked_by}
                onChange={(v) =>
                    f.setData({
                        ...f.data,
                        booked_by: v,
                        rate_basis: rateBasisOptions[v].some(
                            (o) => o.value === f.data.rate_basis,
                        )
                            ? f.data.rate_basis
                            : rateBasisOptions[v][0].value,
                        private_amount: '',
                    })
                }
            />
            <Pick
                label="Rate basis"
                options={choices(rateBasisOptions[f.data.booked_by])}
                value={f.data.rate_basis}
                onChange={(v) => f.setData('rate_basis', v)}
            />
            <label>
                <input
                    type="checkbox"
                    checked={f.data.charge_by_hand}
                    onChange={(e) =>
                        f.setData('charge_by_hand', e.target.checked)
                    }
                />{' '}
                Charge manually
            </label>
            {!f.data.charge_by_hand && (
                <label>
                    Price ({currency})
                    <Input
                        required
                        inputMode="decimal"
                        value={f.data.default_amount}
                        onChange={(e) =>
                            f.setData('default_amount', e.target.value)
                        }
                    />
                </label>
            )}
            {f.data.booked_by === 'person' && (
                <label>
                    Private price ({currency})
                    <Input
                        inputMode="decimal"
                        value={f.data.private_amount}
                        onChange={(e) =>
                            f.setData('private_amount', e.target.value)
                        }
                    />
                </label>
            )}
            {kind === 'activity' && (
                <>
                    <label>
                        <input
                            type="checkbox"
                            checked={f.data.needs_guide}
                            onChange={(e) =>
                                f.setData('needs_guide', e.target.checked)
                            }
                        />{' '}
                        Requires guide
                    </label>
                    <label>
                        <input
                            type="checkbox"
                            checked={f.data.needs_boat}
                            onChange={(e) =>
                                f.setData('needs_boat', e.target.checked)
                            }
                        />{' '}
                        Requires boat
                    </label>
                </>
            )}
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
        </Editor>
    );
}
