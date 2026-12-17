import { Head, Link } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/partner';
import { useState } from 'react';
import { PropertyManagement } from '@/features/admin/property-management';

type Props = {
    partner: { name: string };
    property: App.Data.Property.PropertySummaryData;
};

export default function PartnerPropertyShow({ partner, property }: Props) {
    const [open, setOpen] = useState(false);
    return (
        <div className="mx-auto grid w-full max-w-4xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`${property.name} · ${partner.name}`} />
            <div className="text-sm">
                <Link href={index()} className="underline">
                    Assigned properties
                </Link>
            </div>
            <PageHeader
                title={property.name}
                description={`${property.code} · Assigned to ${partner.name}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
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
                        <Button size="sm" onClick={() => setOpen(true)}>
                            View as staff
                        </Button>
                        {open && (
                            <PropertyManagement
                                action="support"
                                property={property}
                                close={() => setOpen(false)}
                            />
                        )}
                    </div>
                }
            />

            <section className="grid gap-3 rounded-xl border p-5 text-sm">
                <h2 className="font-semibold">Support access policy</h2>
                <p className="text-muted-foreground">
                    Opening a support view requires a documented reason. Support
                    sessions can make changes, are logged in the property audit
                    trail, and the owner is told about refunds and voids.
                </p>
            </section>
        </div>
    );
}
