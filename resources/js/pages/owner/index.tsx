import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/owner';
import { accept, decline } from '@/routes/owner/links';

type Props = {
    properties: { code: string; name: string; unitCount: number }[];
    invitations: {
        linkId: number;
        propertyName: string;
        ownerName: string;
    }[];
};

export default function OwnerIndex({ properties, invitations }: Props) {
    const [busyId, setBusyId] = useState<number | null>(null);

    function respond(linkId: number, acceptInvite: boolean) {
        setBusyId(linkId);
        router.post(
            acceptInvite ? accept.url(linkId) : decline.url(linkId),
            {},
            { preserveScroll: true, onFinish: () => setBusyId(null) },
        );
    }

    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Owner portal" />
            <PageHeader
                title="Your properties"
                description="Select a property to view your units, bookings, occupancy and issued statements."
            />

            {invitations.length > 0 && (
                <section className="grid gap-3 rounded-xl border border-amber-300 bg-amber-50/50 p-5 dark:border-amber-800 dark:bg-amber-950/30">
                    <h2 className="font-semibold">Pending invitations</h2>
                    <ul className="divide-y rounded-lg border bg-background">
                        {invitations.map((inv) => (
                            <li
                                key={inv.linkId}
                                className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                            >
                                <div>
                                    <p className="font-medium">
                                        {inv.propertyName}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Owner profile: {inv.ownerName}
                                    </p>
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        size="sm"
                                        disabled={busyId === inv.linkId}
                                        onClick={() =>
                                            respond(inv.linkId, true)
                                        }
                                    >
                                        Accept
                                    </Button>
                                    <ConfirmButton
                                        size="sm"
                                        variant="outline"
                                        disabled={busyId === inv.linkId}
                                        title={`Decline invitation from ${inv.propertyName}?`}
                                        description="You will not be linked to this property unless invited again."
                                        confirmLabel="Decline"
                                        onConfirm={() =>
                                            respond(inv.linkId, false)
                                        }
                                    >
                                        Decline
                                    </ConfirmButton>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {!properties.length ? (
                <EmptyState
                    title="No active properties"
                    description="Once a property links your owner account and goes live, it will appear here."
                />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {properties.map((property) => (
                        <Link
                            key={property.code}
                            href={show(property.code)}
                            className="grid gap-2 rounded-xl border p-5 transition-colors hover:border-primary"
                        >
                            <strong className="text-base">
                                {property.name}
                            </strong>
                            <p className="text-sm text-muted-foreground">
                                {property.unitCount}{' '}
                                {property.unitCount === 1 ? 'unit' : 'units'} ·{' '}
                                {property.code}
                            </p>
                        </Link>
                    ))}
                </div>
            )}
        </main>
    );
}
