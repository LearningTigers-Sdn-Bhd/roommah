import { Link, usePage } from '@inertiajs/react';
import {
    Directory,
    directory,
    type Facility,
} from '@/features/facilities/directory';
import {
    FacilityEditor,
    type Options,
} from '@/features/facilities/facility-editor';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { Button } from '@/components/ui/button';
export default function Index({
    facilities,
    ...props
}: Options & { facilities: Facility[] }) {
    const code = usePage().props.currentProperty!.code;
    const api = directory(props.kind);
    const f = useRefusableForm({});
    return (
        <Directory
            title={props.kind === 'activity' ? 'Activities' : 'Facilities'}
        >
            <FacilityEditor {...props} />
            {!facilities.length && 'No entries yet.'}
            <p role="alert">{f.refusal || Object.values(f.errors).join(' ')}</p>
            {facilities.map((r, i) => (
                <div
                    key={r.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                >
                    <Link className="underline" href={api.show([code, r.id])}>
                        {r.name} · {r.capacity} ·{' '}
                        {r.active ? 'Active' : 'Inactive'}
                    </Link>
                    <Button
                        variant="outline"
                        disabled={!i || f.processing}
                        onClick={() => {
                            const ids = facilities.map((x) => x.id);
                            ids.splice(i, 1);
                            ids.splice(i - 1, 0, r.id);
                            f.transform(() => ({ ids }));
                            f.send(api.reorder(code));
                        }}
                    >
                        Move up
                    </Button>
                </div>
            ))}
        </Directory>
    );
}
