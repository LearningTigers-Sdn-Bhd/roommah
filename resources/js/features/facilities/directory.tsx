import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import activities from '@/routes/settings/activities';
import facilities from '@/routes/settings/facilities';
export type Kind = App.Enums.Facilities.FacilityKind;
export type Facility = App.Data.Facilities.FacilityData;
export type Choice = { value: string; label: string };
export function choices(items: Choice[]) {
    return items.map((o) => ({ id: o.value, name: o.label }));
}
export function directory(kind: Kind) {
    return kind === 'activity' ? activities : facilities;
}
export function Directory({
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
                    Facilities: facilities,
                    Activities: activities,
                    Guides: activities.guides,
                    Boats: activities.boats,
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
