import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import { Setup, type Vehicle } from '@/features/transportation/setup';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/settings/transportation/vehicles';
type Item = Vehicle;
function Edit({ row, modes = [] }: { row?: Item; modes?: string[] }) {
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        name: row?.name ?? '',
        active: row?.active ?? true,
        mode: row?.mode ?? modes[0],
        registration: row?.registration ?? '',
        seats: String(row?.seats ?? ''),
    });

    return (
        <Editor
            title={
                row
                    ? row.name +
                      ' · ' +
                      row.mode +
                      (row.active ? '' : ' · Inactive')
                    : 'Add vehicle'
            }
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
            save={() => {
                if (
                    !row?.active ||
                    f.data.active ||
                    window.confirm('Mark this entry inactive?')
                )
                    f.send(row ? update([code, row.id]) : store(code), () => {
                        if (!row) f.reset();
                    });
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
            {!row && (
                <Pick
                    label="Mode"
                    value={f.data.mode}
                    options={modes.map((id) => ({ id, name: id }))}
                    onChange={(v) => f.setData('mode', v)}
                />
            )}
            <label>
                Registration
                <Input
                    value={f.data.registration}
                    onChange={(e) => f.setData('registration', e.target.value)}
                />
            </label>
            <label>
                Seats
                <Input
                    type="number"
                    min="1"
                    value={f.data.seats}
                    onChange={(e) => f.setData('seats', e.target.value)}
                />
            </label>
            <label>
                <input
                    type="checkbox"
                    checked={f.data.active}
                    onChange={(e) => f.setData('active', e.target.checked)}
                />{' '}
                Available
            </label>
        </Editor>
    );
}
export default function Index({
    vehicles,
    modes,
}: {
    vehicles: Item[];
    modes?: string[];
}) {
    return (
        <Setup title="Transport vehicles">
            <Edit modes={modes} />
            {!vehicles.length && 'No vehicles yet.'}
            {vehicles.map((row) => (
                <Edit key={row.id} row={row} modes={modes} />
            ))}
        </Setup>
    );
}
