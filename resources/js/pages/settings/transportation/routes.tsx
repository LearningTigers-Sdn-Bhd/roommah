import { Link, usePage } from '@inertiajs/react';
import { Setup } from '@/features/transportation/setup';
import {
    RouteEditor,
    type Options,
    type Route,
} from '@/features/transportation/route-editor';
import { show } from '@/routes/settings/transportation/routes';
export default function Routes({
    routes,
    ...options
}: Options & { modes: string[]; routes: Route[] }) {
    const code = usePage().props.currentProperty!.code;
    return (
        <Setup title="Transport routes">
            <RouteEditor {...options} />
            {!routes.length && 'No routes yet.'}
            {routes.map((r) => (
                <Link
                    key={r.id}
                    className="rounded-xl border bg-card p-4 hover:underline"
                    href={show([code, r.id])}
                >
                    {r.name} · {r.place} · {r.mode} ·{' '}
                    {r.active ? 'Available' : 'Inactive'}
                </Link>
            ))}
        </Setup>
    );
}
