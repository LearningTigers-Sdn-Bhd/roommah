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
export default function Show(props: Options & { facility: Facility }) {
    const code = usePage().props.currentProperty!.code;
    const api = directory(props.kind);
    const r = props.facility;
    const target = props.kind === 'activity' ? 'facility' : 'activity';
    const f = useRefusableForm({});
    return (
        <Directory title={r.name}>
            <Link className="underline" href={api.sessions.index([code, r.id])}>
                Manage sessions
            </Link>
            <FacilityEditor key={JSON.stringify(r)} {...props} />
            <div className="flex flex-wrap gap-2">
                <Button
                    disabled={f.processing}
                    variant="outline"
                    onClick={() => {
                        if (window.confirm('Change availability?')) {
                            f.transform(() => ({ active: !r.active }));
                            f.send(api.active([code, r.id]));
                        }
                    }}
                >
                    {r.active ? 'Deactivate' : 'Activate'}
                </Button>
                <Button
                    disabled={f.processing}
                    variant="outline"
                    onClick={() => {
                        if (
                            window.confirm('Move this entry to ' + target + '?')
                        ) {
                            f.transform(() => ({ kind: target }));
                            f.send(api.move([code, r.id]));
                        }
                    }}
                >
                    Move to {target}
                </Button>
            </div>
            <p role="alert">{f.refusal || Object.values(f.errors).join(' ')}</p>
        </Directory>
    );
}
