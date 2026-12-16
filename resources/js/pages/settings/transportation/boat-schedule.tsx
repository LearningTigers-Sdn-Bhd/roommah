import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage, Link } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import {
    Crew,
    Times,
    type Fleet,
    type Person,
} from '@/features/transportation/boat-fields';
import { Setup } from '@/features/transportation/setup';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/settings/transportation/departures';
import { show } from '@/routes/settings/transportation/routes';
type Departure = {
    id: number;
    direction: string;
    leavesAt: string;
    arrivesAt: string;
    pickupPoint: string | null;
    seats: number | null;
    chargeItemId: number | null;
    defaultVehicleId: number | null;
    active: boolean;
    crew: number[];
};
type Props = Fleet & { route: Person; fares: Person[] };
function Edit({
    route,
    crew,
    vehicles,
    fares,
    row: r,
}: Props & { row?: Departure }) {
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        direction: r?.direction ?? 'in',
        leaves_at: r?.leavesAt ?? '',
        arrives_at: r?.arrivesAt ?? '',
        pickup_point: r?.pickupPoint ?? '',
        seats: String(r?.seats ?? ''),
        charge_item_id: r?.chargeItemId ?? null,
        default_vehicle_id: r?.defaultVehicleId ?? null,
        active: r?.active ?? true,
        crew: r?.crew ?? [],
    });
    return (
        <Editor
            title={
                r
                    ? r.leavesAt +
                      ' – ' +
                      r.arrivesAt +
                      ' · ' +
                      r.direction +
                      (r.active ? '' : ' · Inactive')
                    : 'Add departure'
            }
            pending={f.processing}
            refusal={f.refusal}
            errors={f.errors}
            save={() => {
                if (!r || window.confirm('Change the recurring departure?'))
                    f.send(
                        r
                            ? update([code, route.id, r.id])
                            : store([code, route.id]),
                        () => {
                            if (!r) f.reset();
                        },
                    );
            }}
        >
            <Times
                value={f.data}
                change={(patch) => f.setData({ ...f.data, ...patch })}
            />
            <label>
                Pickup point
                <Input
                    value={f.data.pickup_point}
                    onChange={(e) => f.setData('pickup_point', e.target.value)}
                />
            </label>
            <label>
                Seats
                <Input
                    type="number"
                    min={1}
                    value={f.data.seats}
                    onChange={(e) => f.setData('seats', e.target.value)}
                />
            </label>
            <Pick
                label="Default boat"
                optional
                value={f.data.default_vehicle_id}
                options={vehicles}
                onChange={(v) =>
                    f.setData('default_vehicle_id', Number(v) || null)
                }
            />
            <Pick
                label="Fare"
                optional
                value={f.data.charge_item_id}
                options={fares}
                onChange={(v) => f.setData('charge_item_id', Number(v) || null)}
            />
            <Crew
                members={crew}
                selected={f.data.crew}
                change={(v) => f.setData('crew', v)}
            />
            <label>
                <input
                    type="checkbox"
                    checked={f.data.active}
                    onChange={(e) => f.setData('active', e.target.checked)}
                />{' '}
                Active
            </label>
        </Editor>
    );
}
export default function Schedule({
    departures,
    ...props
}: Props & { departures: Departure[] }) {
    const code = usePage().props.currentProperty!.code;
    return (
        <Setup title={props.route.name + ' schedule'}>
            <Link className="underline" href={show([code, props.route.id])}>
                Back to route
            </Link>
            <Edit {...props} />
            {!departures.length && 'No departures scheduled.'}
            {departures.map((row) => (
                <Edit {...props} key={row.id} row={row} />
            ))}
        </Setup>
    );
}
