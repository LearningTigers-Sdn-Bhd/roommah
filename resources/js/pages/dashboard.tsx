import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Building2 } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { PropertyStatus } from '@/features/dashboard/property-status';
import { dashboard } from '@/routes/property';

export default function Dashboard() {
    const { accessibleProperties } = usePage().props;
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Your properties" />
            <PageHeader
                title="Your properties"
                description="Choose a property to open its workspace."
            />
            {accessibleProperties.length === 0 ? (
                <EmptyState
                    title="No properties yet"
                    description="Ask the property owner to invite you to their team."
                />
            ) : (
                <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {accessibleProperties.map((property) => (
                        <li key={property.code} className="min-w-0">
                            <Link
                                href={dashboard(property.code)}
                                className="group grid h-full gap-5 rounded-xl border bg-card p-5 shadow-xs transition-colors hover:border-foreground/40 focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <div className="flex items-center justify-between gap-3">
                                    <Building2
                                        aria-hidden
                                        className="size-5 text-muted-foreground"
                                    />
                                    <PropertyStatus status={property.status} />
                                </div>
                                <div className="flex items-end justify-between gap-3">
                                    <div className="min-w-0 wrap-anywhere">
                                        <p className="font-mono text-xs text-muted-foreground">
                                            {property.code}
                                        </p>
                                        <h2 className="text-lg font-semibold tracking-tight">
                                            {property.name}
                                        </h2>
                                    </div>
                                    <ArrowUpRight
                                        aria-hidden
                                        className="size-5 shrink-0 text-muted-foreground group-hover:text-foreground"
                                    />
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
