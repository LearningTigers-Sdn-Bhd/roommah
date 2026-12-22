import { useForm } from '@inertiajs/react';
import type { MyKadCard } from '@/features/guests/mykad';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { update } from '@/routes/guests';

function values(guest: App.Data.Guests.GuestData) {
    return {
        full_name: guest.fullName,
        email: guest.email ?? '',
        phone: guest.phone ?? '',
        date_of_birth: guest.dateOfBirth ?? '',
        gender: guest.gender ?? '',
        preferred_locale: guest.preferredLocale ?? '',
        nationality_code: guest.nationalityCode ?? '',
        address_line1: guest.addressLine1 ?? '',
        address_line2: guest.addressLine2 ?? '',
        city: guest.city ?? '',
        state: guest.state ?? '',
        postal_code: guest.postalCode ?? '',
        country_code: guest.countryCode ?? '',
        tags: guest.tags.map((tag) => tag.name),
        identity_type: 'mykad',
        identity_number: '',
        identity_country_code: '',
        identity_photo: null as File | null,
    };
}

export type GuestField = keyof ReturnType<typeof values>;

/** The whole profile as one form. Each tile edits a few of its fields. */
export function useGuestForm(
    property: string,
    guest: App.Data.Guests.GuestData,
    documents: App.Data.Guests.GuestIdentityDocumentData[] | null,
) {
    const form = useForm(values(guest));
    const unsaved = useUnsavedChanges(form.isDirty);
    const saved = documents?.find(
        (document) => document.type === form.data.identity_type,
    );

    function save(done: () => void, failed: (field: string) => void) {
        form.transform(
            ({
                identity_type,
                identity_number,
                identity_country_code,
                identity_photo,
                ...profile
            }) => ({
                ...profile,
                // PHP reads files only from POST, so the update is spoofed.
                _method: 'put',
                ...(identity_number && {
                    identity_type,
                    identity_number,
                    identity_country_code,
                    identity_photo,
                    identity_document_id: saved?.id,
                }),
            }),
        );
        form.post(update({ property, guest: guest.id }).url, {
            preserveScroll: true,
            onError: (errors) => failed(Object.keys(errors)[0]),
            onSuccess: () => {
                form.setData((data) => ({
                    ...data,
                    identity_number: '',
                    identity_photo: null,
                }));
                form.setDefaults();
                done();
            },
        });
    }

    const fill = (card: MyKadCard) =>
        form.setData((data) => ({
            ...data,
            full_name: card.name,
            nationality_code: 'MY',
            date_of_birth: card.dateOfBirth,
            gender: card.gender,
            address_line1: card.addressLine1,
            address_line2: card.addressLine2,
            city: card.city,
            state: card.state,
            postal_code: card.postalCode,
            country_code: 'MY',
            ...(documents && {
                identity_type: 'mykad',
                identity_number: card.icNumber,
                identity_country_code: 'MY',
                identity_photo: card.photo,
            }),
        }));

    return { form, initial: values(guest), unsaved, saved, save, fill };
}
