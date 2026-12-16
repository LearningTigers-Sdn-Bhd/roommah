import { index as schedule } from '@/routes/settings/transportation/departures';
import { Link, usePage } from '@inertiajs/react';
import { Setup } from '@/features/transportation/setup';
import {
    RouteEditor,
    type Options,
    type Route,
} from '@/features/transportation/route-editor';
import { available, destroy } from '@/routes/settings/transportation/routes';
import { Button } from '@/components/ui/button';
import { useRefusableForm } from '@/hooks/use-refusable-form';
export default function Detail(props: Options & { route: Route }) {
    const r = props.route;
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({ active: !r.active });
    return (
        <Setup title={r.name + ' · ' + r.mode}>
            {r.mode === 'boat' && (
                <Link className="underline" href={schedule([code, r.id])}>
                    Departure schedule
                </Link>
            )}
            <RouteEditor {...props} />
            <div className="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    disabled={f.processing}
                    onClick={() => {
                        if (window.confirm('Change route availability?')) {
                            f.setData('active', !r.active);
                            f.transform(() => ({ active: !r.active }));
                            f.send(available([code, r.id]));
                        }
                    }}
                >
                    {r.active ? 'Deactivate' : 'Make available'}
                </Button>
                <Button
                    variant="destructive"
                    disabled={f.processing}
                    onClick={() => {
                        if (window.confirm('Delete this route?'))
                            f.send(destroy([code, r.id]));
                    }}
                >
                    Delete route
                </Button>
            </div>
            <p role="alert">{f.refusal}</p>
        </Setup>
    );
}
