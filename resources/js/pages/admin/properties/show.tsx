import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { AssistantSettings } from '@/features/admin/assistant-settings';
import {
    PropertyFeaturesCard,
    type PropertyFeatureFlags,
} from '@/features/admin/property-features-card';
import {
    commissions as propertyCommissions,
    goLive,
    index as propertiesIndex,
    reactivate,
    suspend,
} from '@/routes/admin/properties';
import { show as channelsShow } from '@/routes/admin/properties/channels';
import { review as goLiveReview } from '@/routes/admin/properties/go-live';
import { show as ownerShow } from '@/routes/admin/properties/owner';
import { show as supportAccessShow } from '@/routes/support/access';

type Props = {
    property: App.Data.Property.AdminPropertyDetailData;
    settings: App.Data.Property.PropertySettingData | null;
    ageGroups: {
        id: number;
        label: string;
        min_age: number;
        max_age: number;
    }[];
    licences: {
        id: number;
        label: string;
        number: string;
        show_on_documents?: boolean;
    }[];
    logo: { id: number; url: string; name: string } | null;
    photos: { id: number; url: string; name: string }[];
    features: PropertyFeatureFlags;
    partnerId: number | null;
    partners: { id: number; name: string }[];
};

const statusTone = (status: string) =>
    status === 'live'
        ? 'success'
        : status === 'suspended'
          ? 'danger'
          : status === 'pending_approval'
            ? 'warning'
            : 'neutral';

export default function PropertyShow({
    property,
    settings,
    ageGroups,
    licences,
    logo,
    photos,
    features,
    partnerId,
    partners,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`${property.name} (${property.code})`} />
            <div className="text-sm">
                <Link href={propertiesIndex()} className="underline">
                    Properties
                </Link>
            </div>
            <PageHeader
                title={property.name}
                description={`${property.code} · ${property.type?.replaceAll('_', ' ') ?? 'Property'}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge tone={statusTone(property.status)}>
                            {property.status.replaceAll('_', ' ')}
                        </StatusBadge>
                        {property.status === 'pending_approval' && (
                            <Button asChild size="sm">
                                <Link href={goLiveReview(property.code)}>
                                    Review go-live
                                </Link>
                            </Button>
                        )}
                        <Button asChild size="sm" variant="outline">
                            <Link href={ownerShow(property.code)}>Owner</Link>
                        </Button>
                        {features.channels && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={channelsShow(property.code)}>
                                    Channels
                                </Link>
                            </Button>
                        )}
                        {!locked && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={propertyCommissions(property.code)}>
                                    Commissions
                                </Link>
                            </Button>
                        )}
                        <Button asChild size="sm" variant="outline">
                            <Link href={supportAccessShow(property.code)}>
                                Support view
                            </Link>
                        </Button>
                    </div>
                }
            />

            <section className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
                <div className="text-sm">
                    <p className="font-medium">Operational status</p>
                    <p className="text-muted-foreground">
                        {property.went_live_at ? (
                            <>
                                Went live{' '}
                                <DateText value={property.went_live_at} />
                            </>
                        ) : (
                            'Not live yet.'
                        )}
                        {property.suspended_at && (
                            <>
                                {' '}
                                · Suspended{' '}
                                <DateText value={property.suspended_at} />
                            </>
                        )}
                    </p>
                </div>
                {!locked && (
                    <div className="flex flex-wrap gap-2">
                        {property.status === 'suspended' ? (
                            <Form action={reactivate(property.code)}>
                                {({ processing, submit }) => (
                                    <ConfirmButton
                                        disabled={processing}
                                        title={`Reactivate ${property.name}?`}
                                        description="Restores the property to its status prior to suspension."
                                        confirmLabel="Reactivate"
                                        onConfirm={() => submit()}
                                    >
                                        Reactivate property
                                    </ConfirmButton>
                                )}
                            </Form>
                        ) : (
                            <>
                                {property.status !== 'live' && (
                                    <Form action={goLive(property.code)}>
                                        {({ processing, submit }) => (
                                            <ConfirmButton
                                                variant="secondary"
                                                disabled={processing}
                                                title={`Make ${property.name} live?`}
                                                description="Marks the property live and opens its first business date."
                                                confirmLabel="Make live"
                                                onConfirm={() => submit()}
                                            >
                                                Make live
                                            </ConfirmButton>
                                        )}
                                    </Form>
                                )}
                                <Form action={suspend(property.code)}>
                                    {({ processing, submit }) => (
                                        <ConfirmButton
                                            variant="destructive"
                                            disabled={processing}
                                            title={`Suspend ${property.name}?`}
                                            description="Blocks staff access and operations until reactivated."
                                            confirmLabel="Suspend"
                                            onConfirm={() => submit()}
                                        >
                                            Suspend property
                                        </ConfirmButton>
                                    )}
                                </Form>
                            </>
                        )}
                    </div>
                )}
            </section>

            <div className="grid gap-6 lg:grid-cols-2">
                <section className="grid gap-3 rounded-xl border p-5 text-sm">
                    <h2 className="font-semibold">Property profile</h2>
                    <dl className="grid gap-2 sm:grid-cols-[9rem_1fr]">
                        <dt className="text-muted-foreground">Address</dt>
                        <dd>
                            {[
                                property.address_line1,
                                property.address_line2,
                                property.city,
                                property.state_code,
                                property.postal_code,
                                property.country_code,
                            ]
                                .filter(Boolean)
                                .join(', ') || '—'}
                        </dd>
                        <dt className="text-muted-foreground">Contact email</dt>
                        <dd>{property.contact_email ?? '—'}</dd>
                        <dt className="text-muted-foreground">Contact phone</dt>
                        <dd>{property.contact_phone ?? '—'}</dd>
                        <dt className="text-muted-foreground">Legal name</dt>
                        <dd>{property.legal_name ?? '—'}</dd>
                        <dt className="text-muted-foreground">Registration</dt>
                        <dd>{property.registration_number ?? '—'}</dd>
                        <dt className="text-muted-foreground">TIN</dt>
                        <dd>{property.tin ?? '—'}</dd>
                    </dl>
                    {logo && (
                        <div className="pt-2">
                            <p className="mb-1 text-xs text-muted-foreground">
                                Logo
                            </p>
                            <img
                                src={logo.url}
                                alt={property.name}
                                className="h-14 rounded border object-contain p-1"
                            />
                        </div>
                    )}
                </section>

                <section className="grid gap-3 rounded-xl border p-5 text-sm">
                    <h2 className="font-semibold">Configuration</h2>
                    {settings ? (
                        <dl className="grid gap-2 sm:grid-cols-[9rem_1fr]">
                            <dt className="text-muted-foreground">Currency</dt>
                            <dd>{settings.currency}</dd>
                            <dt className="text-muted-foreground">Time zone</dt>
                            <dd>{settings.time_zone}</dd>
                            <dt className="text-muted-foreground">
                                Check-in / out
                            </dt>
                            <dd>
                                {settings.check_in_time ?? '—'} /{' '}
                                {settings.check_out_time ?? '—'}
                            </dd>
                            <dt className="text-muted-foreground">
                                Age groups
                            </dt>
                            <dd>
                                {ageGroups.length
                                    ? ageGroups
                                          .map(
                                              (g) =>
                                                  `${g.label} (${g.min_age}–${g.max_age})`,
                                          )
                                          .join(', ')
                                    : '—'}
                            </dd>
                            <dt className="text-muted-foreground">Licences</dt>
                            <dd>
                                {licences.length
                                    ? licences
                                          .map((l) => `${l.label}: ${l.number}`)
                                          .join('; ')
                                    : '—'}
                            </dd>
                        </dl>
                    ) : (
                        <p className="text-muted-foreground">
                            No property settings configured yet.
                        </p>
                    )}
                    {photos.length > 0 && (
                        <div className="pt-2">
                            <p className="mb-2 text-xs text-muted-foreground">
                                Photos ({photos.length})
                            </p>
                            <div className="grid grid-cols-3 gap-2">
                                {photos.slice(0, 6).map((photo) => (
                                    <img
                                        key={photo.id}
                                        src={photo.url}
                                        alt={photo.name}
                                        className="aspect-video w-full rounded border object-cover"
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </section>
            </div>

            {!locked && (
                <AssistantSettings
                    key={property.code}
                    code={property.code}
                    admin
                />
            )}
            <PropertyFeaturesCard
                propertyCode={property.code}
                features={features}
                partnerId={partnerId}
                partners={partners}
                locked={locked}
            />
        </div>
    );
}
