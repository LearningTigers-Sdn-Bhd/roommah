import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import { type Vehicle } from './setup';
import { store, update } from '@/routes/settings/transportation/routes';
import { useRefusableForm } from '@/hooks/use-refusable-form';
type Fare = { id: number; name: string; price: string | null };
export type Route = App.Data.Transportation.TransportRouteData;
export type Options = {
    perPersonFares: Fare[];
    privateFares: Fare[];
    vehicles: Vehicle[];
};
export function RouteEditor({
    route: r,
    modes = [],
    vehicles,
    perPersonFares,
    privateFares,
}: Options & { route?: Route; modes?: string[] }) {
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        name: r?.name ?? '',
        place: r?.place ?? '',
        mode: r?.mode ?? modes[0],
        minutes: String(r?.minutes ?? ''),
        seats: String(r?.seats ?? ''),
        default_vehicle_id: r?.defaultVehicleId ?? null,
        per_person_charge_item_id: r?.perPersonChargeItemId ?? null,
        private_charge_item_id: r?.privateChargeItemId ?? null,
    });
    return (
        <Editor
            title={r ? 'Route details' : 'Add route'}
            open={!!r}
            save={() => f.send(r ? update([code, r.id]) : store(code))}
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
        >
            {!r && (
                <Pick
                    label="Mode"
                    options={modes.map((id) => ({ id, name: id }))}
                    value={f.data.mode}
                    onChange={(mode) =>
                        f.setData({ ...f.data, mode, default_vehicle_id: null })
                    }
                />
            )}
            {(['name', 'place', 'minutes', 'seats'] as const).map((k) => (
                <label key={k} className="capitalize">
                    {k}
                    <Input
                        required={k === 'name' || k === 'place'}
                        type={
                            k === 'minutes' || k === 'seats' ? 'number' : 'text'
                        }
                        value={f.data[k]}
                        onChange={(e) => f.setData(k, e.target.value)}
                    />
                </label>
            ))}
            <Pick
                optional
                label="Default vehicle"
                value={f.data.default_vehicle_id}
                options={vehicles.filter((v) => v.mode === f.data.mode)}
                onChange={(v) =>
                    f.setData('default_vehicle_id', Number(v) || null)
                }
            />
            <Pick
                optional
                label="Per guest fare"
                value={f.data.per_person_charge_item_id}
                options={perPersonFares}
                onChange={(v) =>
                    f.setData('per_person_charge_item_id', Number(v) || null)
                }
            />
            <Pick
                optional
                label="Private fare"
                value={f.data.private_charge_item_id}
                options={privateFares}
                onChange={(v) =>
                    f.setData('private_charge_item_id', Number(v) || null)
                }
            />
        </Editor>
    );
}
