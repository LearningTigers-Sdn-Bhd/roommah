import { Head, Link } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { dashboard } from '@/routes/group';

type Props = {
    groups: {
        id: number;
        name: string;
        propertyCount?: number;
        properties?: { code: string; name: string }[];
    }[];
};

export default function GroupIndex({ groups }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Property groups" />
            <PageHeader
                title="Property groups"
                description="Select a property group to view cross-property dashboards, reservations, forecasts and reports."
            />

            {!groups.length ? (
                <EmptyState
                    title="No property groups available"
                    description="You need access to two or more properties in the same group to use group reporting."
                />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {groups.map((group) => (
                        <Link
                            key={group.id}
                            href={dashboard(group.id)}
                            className="grid gap-2 rounded-xl border p-5 transition-colors hover:border-primary"
                        >
                            <strong className="text-base">{group.name}</strong>
                            <p className="text-sm text-muted-foreground">
                                {group.propertyCount ??
                                    group.properties?.length ??
                                    0}{' '}
                                authorized properties
                            </p>
                        </Link>
                    ))}
                </div>
            )}
        </main>
    );
}
