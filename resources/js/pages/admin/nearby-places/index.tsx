import { Form, Head } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { approve, reject, store, update } from '@/routes/admin/nearby-places';

type Place = {
    id: number;
    name: string;
    googleMapsUrl: string;
    latitude: string;
    longitude: string;
    status: 'pending' | 'approved' | 'rejected';
    statusLabel: string;
    propertyCount: number;
    suggestedBy: string | null;
};

const tone = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
} as const;

export default function NearbyPlaces({ places }: { places: Place[] }) {
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title="Nearby places" />
            <PageHeader
                title="Nearby places"
                description="One shared list. Properties choose from the approved places for their booking website."
            />
            <Form
                action={store()}
                resetOnSuccess
                className="grid min-w-0 gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                {({ errors, processing }) => (
                    <>
                        <label className="grid gap-1">
                            Name
                            <Input name="name" maxLength={255} required />
                            <InputError message={errors.name} />
                        </label>
                        <label className="grid gap-1">
                            Latitude
                            <Input
                                name="latitude"
                                inputMode="decimal"
                                placeholder="5.9804"
                                required
                            />
                            <InputError message={errors.latitude} />
                        </label>
                        <label className="grid gap-1">
                            Longitude
                            <Input
                                name="longitude"
                                inputMode="decimal"
                                placeholder="116.0735"
                                required
                            />
                            <InputError message={errors.longitude} />
                        </label>
                        <label className="grid gap-1 sm:col-span-2 lg:col-span-3">
                            Google Maps link
                            <Input
                                type="url"
                                name="google_maps_url"
                                placeholder="https://maps.app.goo.gl/…"
                                maxLength={2048}
                                required
                            />
                            <InputError message={errors.google_maps_url} />
                        </label>
                        <div className="flex items-end">
                            <Button disabled={processing}>Add place</Button>
                        </div>
                    </>
                )}
            </Form>
            {!places.length ? (
                <EmptyState
                    title="No nearby places yet"
                    description="Add the first place above."
                />
            ) : (
                <div className="divide-y rounded-xl border">
                    {places.map((place) => (
                        <div
                            className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                            key={place.id}
                        >
                            <Form
                                action={update(place.id)}
                                className="flex min-w-0 flex-1 flex-wrap items-center gap-2"
                            >
                                {({ errors, processing }) => (
                                    <div className="grid min-w-0 flex-1 gap-1">
                                        <div className="flex gap-2">
                                            <Input
                                                name="name"
                                                aria-label={`Name of ${place.name}`}
                                                defaultValue={place.name}
                                                maxLength={255}
                                                required
                                            />
                                            <Button
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                Save name
                                            </Button>
                                        </div>
                                        <InputError message={errors.name} />
                                        <p className="text-muted-foreground">
                                            <a
                                                className="underline"
                                                href={place.googleMapsUrl}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                Open in Google Maps
                                            </a>{' '}
                                            · {place.propertyCount}{' '}
                                            {place.propertyCount === 1
                                                ? 'property'
                                                : 'properties'}
                                            {place.suggestedBy &&
                                                ` · Suggested by ${place.suggestedBy}`}
                                        </p>
                                    </div>
                                )}
                            </Form>
                            <StatusBadge tone={tone[place.status]}>
                                {place.statusLabel}
                            </StatusBadge>
                            <div className="flex gap-2">
                                {place.status !== 'approved' && (
                                    <Form action={approve(place.id)}>
                                        <Button size="sm">Approve</Button>
                                    </Form>
                                )}
                                {place.status !== 'rejected' && (
                                    <Form action={reject(place.id)}>
                                        <Button size="sm" variant="outline">
                                            Reject
                                        </Button>
                                    </Form>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
