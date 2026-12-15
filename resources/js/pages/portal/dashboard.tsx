import { Head, Link } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { property } from '@/routes/portal';

type Props = {
    invitations: {
        link_id: number;
        property_code: string;
        property_name: string;
        company_name: string;
        status: string;
    }[];
    properties: {
        property_code: string;
        property_name: string;
        company_name: string;
        open: boolean;
        note: string | null;
    }[];
};

export default function PortalDashboard({ invitations, properties }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Company portal" />
            <PageHeader
                title="Company portal"
                description="Select an authorized property to make corporate bookings, view invoices and upload payment slips."
            />

            {invitations.length > 0 && (
                <section className="grid gap-3 rounded-xl border border-amber-300 bg-amber-50/50 p-5 dark:border-amber-800 dark:bg-amber-950/30">
                    <h2 className="font-semibold">Pending invitations</h2>
                    <p className="text-sm text-muted-foreground">
                        Open the invitation link from your email to accept or
                        decline access to these properties.
                    </p>
                    <ul className="divide-y rounded-lg border bg-background text-sm">
                        {invitations.map((inv) => (
                            <li
                                key={inv.link_id}
                                className="flex flex-wrap items-center justify-between gap-2 p-3.5"
                            >
                                <div>
                                    <strong>{inv.property_name}</strong>
                                    <p className="text-xs text-muted-foreground">
                                        {inv.company_name} · {inv.property_code}
                                    </p>
                                </div>
                                <StatusBadge tone="warning">
                                    {inv.status}
                                </StatusBadge>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {!properties.length ? (
                <EmptyState
                    title="No linked properties yet"
                    description="Properties that invite your company will appear here once active."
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
