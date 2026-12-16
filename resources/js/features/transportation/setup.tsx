import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import routes from '@/routes/settings/transportation/routes';
import fares from '@/routes/settings/transportation/fares';
import vehicles from '@/routes/settings/transportation/vehicles';
import crew from '@/routes/settings/transportation/crew';
export function Setup({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const { currentProperty, supportAccess } = usePage().props;
    if (!currentProperty) return null;
    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title={title} />
            <PageHeader title={title} />
            <nav className="flex flex-wrap gap-1">
                {Object.entries({
                    Routes: routes,
                    Fares: fares,
                    Vehicles: vehicles,
                    Crew: crew,
                }).map(([name, api]) => (
                    <Button key={name} variant="outline" asChild>
                        <Link href={api.index(currentProperty.code)}>
                            {name}
                        </Link>
                    </Button>
                ))}
            </nav>
            <fieldset
                disabled={Boolean(supportAccess)}
                className="grid min-w-0 gap-4"
            >
                {children}
            </fieldset>
        </div>
    );
}
export type Vehicle = {
    id: number;
    name: string;
    mode: string;
    seats: number | null;
    registration: string | null;
    active: boolean;
};
