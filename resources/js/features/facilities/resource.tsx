import { usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Editor } from '@/features/transportation/setup';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import activities from '@/routes/settings/activities';
import { Directory } from './directory';
type Item =
    | App.Data.Facilities.FacilityBoatData
    | App.Data.Facilities.FacilityGuideData;
type Kind = 'boats' | 'guides';
function Edit({ kind, row }: { kind: Kind; row?: Item }) {
    const code = usePage().props.currentProperty!.code;
    const api = activities[kind];
    const f = useRefusableForm({
        name: row?.name ?? '',
        active: row?.active ?? true,
        phone: row && 'phone' in row ? (row.phone ?? '') : '',
        seats: row && 'seats' in row ? String(row.seats ?? '') : '',
    });
    const remove = useRefusableForm({});
    return (
        <Editor
            title={
                row
                    ? row.name + (row.active ? '' : ' · Inactive')
                    : kind === 'guides'
                      ? 'Add guide'
                      : 'Add boat'
            }
            save={() =>
                f.send(
                    row ? api.update([code, row.id]) : api.store(code),
                    () => {
                        if (!row) f.reset();
                    },
                )
            }
            pending={f.processing || remove.processing}
            errors={f.errors}
            refusal={f.refusal ?? remove.refusal}
        >
            <label>
                Name
                <Input
                    required
                    value={f.data.name}
                    onChange={(e) => f.setData('name', e.target.value)}
                />
            </label>
            {kind === 'guides' ? (
                <label>
                    Phone
                    <Input
                        type="tel"
                        value={f.data.phone}
                        onChange={(e) => f.setData('phone', e.target.value)}
                    />
                </label>
            ) : (
                <label>
                    Seats
                    <Input
                        type="number"
                        min="1"
                        value={f.data.seats}
                        onChange={(e) => f.setData('seats', e.target.value)}
                    />
                </label>
            )}
            <label>
                <input
                    type="checkbox"
                    checked={f.data.active}
                    onChange={(e) => f.setData('active', e.target.checked)}
                />{' '}
                Available
            </label>
            {row && (
                <Button
                    type="button"
                    variant="destructive"
                    onClick={() => {
                        if (window.confirm('Delete ' + row.name + '?'))
                            remove.send(api.destroy([code, row.id]));
                    }}
                >
                    Delete
                </Button>
            )}
        </Editor>
    );
}
export function Resources({ kind, rows }: { kind: Kind; rows: Item[] }) {
    return (
        <Directory title={'Activity ' + kind}>
            <Edit kind={kind} />
            {!rows.length && 'No ' + kind + ' yet.'}
            {rows.map((row) => (
                <Edit key={row.id} row={row} kind={kind} />
            ))}
        </Directory>
    );
}
