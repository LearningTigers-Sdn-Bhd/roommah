import { Head, Link } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { property } from '@/routes/portal';

type Props = {
    properties: {
        property_code: string;
        property_name: string;
        company_name: string;
        open: boolean;
        note: string | null;
    }[];
};

export default function PortalProperties({ properties }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Authorized properties" />
            <PageHeader
                title="Authorized properties"
                description="Properties your corporate account is linked to."
            />

            {!properties.length ? (
                <EmptyState
                    title="No authorized properties"
                    description="Once a property activates your corporate link, it will appear here."
                />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {properties.map((item) =>
                        item.open ? (
                            <Link
                                key={item.property_code}
                                href={property(item.property_code)}
                                className="grid gap-2 rounded-xl border p-5 transition-colors hover:border-primary"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <strong>{item.property_name}</strong>
                                    <StatusBadge tone="success">
                                        Open
                                    </StatusBadge>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {item.company_name} · {item.property_code}
                                </p>
                            </Link>
                        ) : (
                            <div
                                key={item.property_code}
                                className="grid gap-2 rounded-xl border p-5 opacity-75"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <strong>{item.property_name}</strong>
                                    <StatusBadge tone="neutral">
                                        {item.note ?? 'Unavailable'}
                                    </StatusBadge>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {item.company_name} · {item.property_code}
                                </p>
                            </div>
                        ),
                    )}
                </div>
            )}
        </main>
    );
}
