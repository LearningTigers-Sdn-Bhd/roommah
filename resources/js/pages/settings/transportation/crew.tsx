import { usePage } from '@inertiajs/react';
import { Editor, Setup } from '@/features/transportation/setup';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update, destroy } from '@/routes/settings/transportation/crew';
type Item = {
    id: number;
    name: string;
    phone: string | null;
    worksFor: string | null;
    active: boolean;
};
function Edit({ row, modes: _modes }: { row?: Item; modes?: string[] }) {
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        name: row?.name ?? '',
        active: row?.active ?? true,
        phone: row?.phone ?? '',
        works_for: row?.worksFor ?? '',
    });
    const remove = useRefusableForm({});
    return (
        <Editor
            title={
                row
                    ? row.name + (row.active ? '' : ' · Inactive')
                    : 'Add crew member'
            }
            pending={f.processing || remove.processing}
            errors={f.errors}
            refusal={f.refusal ?? remove.refusal}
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
            <label>
                Phone
                <Input
                    type="tel"
                    value={f.data.phone}
                    onChange={(e) => f.setData('phone', e.target.value)}
                />
            </label>
            <label>
                Works for
                <Input
                    value={f.data.works_for}
                    onChange={(e) => f.setData('works_for', e.target.value)}
                />
            </label>
            {row && (
                <button
                    className="text-destructive"
                    type="button"
                    onClick={() => {
                        if (
                            window.confirm(
                                'Remove ' + row.name + ' from the crew?',
                            )
                        )
                            remove.send(destroy([code, row.id]));
                    }}
                >
                    Remove crew member
                </button>
            )}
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
    crew,
    modes,
}: {
    crew: Item[];
    modes?: string[];
}) {
    return (
        <Setup title="Transport crew">
            <Edit modes={modes} />
            {!crew.length && 'No crew yet.'}
            {crew.map((row) => (
                <Edit key={row.id} row={row} modes={modes} />
            ))}
        </Setup>
    );
}
