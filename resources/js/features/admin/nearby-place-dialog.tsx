import { Form } from '@inertiajs/react';
import { Link2, MapPin, Navigation } from 'lucide-react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PartnerField as IconField } from '@/features/admin/partner-field';
import { store, update } from '@/routes/admin/nearby-places';
import type { FlashToast } from '@/types/ui';

type Props = {
    /** Edits this place. Without it, a new one is added. */
    place?: {
        id: number;
        name: string;
        latitude: string;
        longitude: string;
        googleMapsUrl: string;
    };
    close: () => void;
};

export function NearbyPlaceDialog({ place, close }: Props) {
    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="sm:max-w-[540px]">
                <DialogHeader icon={<MapPin />}>
                    <DialogTitle>
                        {place ? 'Edit place' : 'Add place'}
                    </DialogTitle>
                    <DialogDescription>
                        {place
                            ? 'The change shows on every property using this place.'
                            : 'Properties choose from this list for their booking website.'}
                    </DialogDescription>
                </DialogHeader>
                <PlaceForm place={place} close={close} />
            </DialogContent>
        </Dialog>
    );
}

function PlaceForm({ place, close }: Props) {
    return (
        <Form
            action={place ? update(place.id) : store()}
            options={{ preserveScroll: true }}
            onSuccess={(page) => {
                const toast = page.flash.toast as FlashToast | undefined;
                if (toast?.type === 'success') close();
            }}
            className="grid gap-4"
        >
            {({ errors, processing }) => {
                const field = (
                    name: string,
                    label: string,
                    props: Omit<
                        ComponentProps<typeof IconField>,
                        'label' | 'name'
                    >,
                ) => (
                    <IconField
                        {...props}
                        id={`place-${name}`}
                        name={name}
                        label={label}
                        error={errors[name]}
                    />
                );
                return (
                    <>
                        {field('name', 'Name', {
                            icon: MapPin,
                            placeholder: 'e.g. Gaya Street Market',
                            defaultValue: place?.name,
                            maxLength: 255,
                        })}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {field('latitude', 'Latitude', {
                                icon: Navigation,
                                inputMode: 'decimal',
                                placeholder: 'e.g. 5.9804',
                                defaultValue: place?.latitude,
                            })}
                            {field('longitude', 'Longitude', {
                                icon: Navigation,
                                inputMode: 'decimal',
                                placeholder: 'e.g. 116.0735',
                                defaultValue: place?.longitude,
                            })}
                        </div>
                        {field('google_maps_url', 'Google Maps link', {
                            icon: Link2,
                            type: 'url',
                            placeholder: 'https://maps.app.goo.gl/…',
                            maxLength: 2048,
                            defaultValue: place?.googleMapsUrl,
                        })}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={close}
                            >
                                Cancel
                            </Button>
                            <Button disabled={processing}>
                                {place ? 'Save changes' : 'Add place'}
                            </Button>
                        </DialogFooter>
                    </>
                );
            }}
        </Form>
    );
}
