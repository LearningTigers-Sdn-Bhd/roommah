import { Head, Link } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { show } from '@/routes/partner/properties';

type Props = {
    partner: { name: string };
    properties: {
        data: App.Data.Property.PropertySummaryData[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function PartnerPropertiesIndex({ partner, properties }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Partner portal · ${partner.name}`} />
            <PageHeader
                title={partner.name}
                description="Properties assigned to your partner account."
            />

            {!properties.data.length ? (
                <EmptyState
                    title="No properties assigned yet"
                    description="Properties assigned to your partner account by Roommah administrators will appear here."
                />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {properties.data.map((property) => (
                        <Link
                            key={property.code}
                            href={show(property.code)}
                            className="grid gap-2 rounded-xl border p-5 transition-colors hover:border-primary"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <strong>{property.name}</strong>
                                <StatusBadge
                                    tone={
                                        property.status === 'live'
                                            ? 'success'
                                            : property.status === 'suspended'
                                              ? 'danger'
                                              : 'warning'
                                    }
                                >
                                    {property.status.replaceAll('_', ' ')}
                                </StatusBadge>
                            </div>
                            <p className="font-mono text-xs text-muted-foreground">
                                {property.code}
                            </p>
                        </Link>
                    ))}
                </div>
            )}

            <nav
                aria-label="Partner properties pagination"
                className="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                {properties.prev_page_url ? (
                    <Link className="underline" href={properties.prev_page_url}>
                        Previous
                    </Link>
                ) : (
                    <span />
                )}
                <span className="text-muted-foreground">
                    Page {properties.current_page} of {properties.last_page} ·{' '}
                    {properties.total} properties
                </span>
                {properties.next_page_url ? (
                    <Link className="underline" href={properties.next_page_url}>
                        Next
                    </Link>
                ) : (
                    <span />
                )}
            </nav>
        </main>
    );
}
