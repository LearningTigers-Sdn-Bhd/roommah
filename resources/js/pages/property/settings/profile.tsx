import { Head, router, useForm } from '@inertiajs/react';
import { Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    destroy as destroyLogo,
    store as storeLogo,
} from '@/actions/App/Http/Controllers/Property/PropertyLogoController';
import { update } from '@/actions/App/Http/Controllers/Property/PropertyProfileController';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { ConfirmButton } from '@/components/app/confirm-button';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type PropertyProfileData = {
    id: number;
    code: string;
    name: string;
    about: string | null;
    address_line1: string | null;
    address_line2: string | null;
    city: string | null;
    state_code: string | null;
    postal_code: string | null;
    country_code: string | null;
    contact_email: string | null;
    contact_phone: string | null;
};

type MediaItem = {
    id: number;
    url: string;
    mime_type: string | null;
    size: number;
    order: number;
};

type Props = {
    property: PropertyProfileData;
    countryLocked: boolean;
    logo: MediaItem | null;
};

export default function PropertySettingsProfile({
    property,
    countryLocked,
    logo,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const fileInputRef = useRef<HTMLInputElement>(null);
    const [uploadingLogo, setUploadingLogo] = useState(false);

    const form = useForm({
        name: property.name,
        about: property.about ?? '',
        address_line1: property.address_line1 ?? '',
        address_line2: property.address_line2 ?? '',
        city: property.city ?? '',
        state_code: property.state_code ?? '',
        postal_code: property.postal_code ?? '',
        country_code: property.country_code ?? '',
        contact_email: property.contact_email ?? '',
        contact_phone: property.contact_phone ?? '',
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    function handleLogoUpload(file: File | undefined) {
        if (!file || !editable) return;
        setUploadingLogo(true);
        router.post(
            storeLogo.url(propertyCode),
            { logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => {
                    setUploadingLogo(false);
                    if (fileInputRef.current) fileInputRef.current.value = '';
                },
            },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Property profile" />
            <PropertySettingsNav />
            <PageHeader
                title="Property profile & logo"
                description="Public property name, contact details, address and logo."
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            <FormSection title="Property logo">
                <div className="flex flex-wrap items-center gap-4">
                    {logo ? (
                        <img
                            src={logo.url}
                            alt={`${property.name} logo`}
                            className="h-16 w-auto rounded-md border object-contain p-1"
                        />
                    ) : (
                        <div className="flex h-16 w-28 items-center justify-center rounded-md border border-dashed text-xs text-muted-foreground">
                            No logo
                        </div>
                    )}
                    {editable && (
                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                ref={fileInputRef}
                                type="file"
                                accept="image/*"
                                className="hidden"
                                onChange={(e) =>
                                    handleLogoUpload(e.target.files?.[0])
                                }
                            />
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={uploadingLogo}
                                onClick={() => fileInputRef.current?.click()}
                            >
                                <Upload />
                                {uploadingLogo ? 'Uploading...' : 'Upload logo'}
                            </Button>
                            {logo && (
                                <ConfirmButton
                                    size="sm"
                                    variant="ghost"
                                    title="Remove the property logo?"
                                    description="Documents and emails show the property name until you upload a new logo."
                                    confirmLabel="Remove logo"
                                    onConfirm={() =>
                                        router.delete(
                                            destroyLogo.url(propertyCode),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                    Remove
                                </ConfirmButton>
                            )}
                        </div>
                    )}
                </div>
            </FormSection>

            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.transform((data) => ({
                        name: data.name,
                        about: data.about.trim() || null,
                        address_line1: data.address_line1.trim() || null,
                        address_line2: data.address_line2.trim() || null,
                        city: data.city.trim() || null,
                        state_code: data.state_code.trim() || null,
                        postal_code: data.postal_code.trim() || null,
                        ...(countryLocked
                            ? {}
                            : { country_code: data.country_code.trim() }),
                        contact_email: data.contact_email.trim() || null,
                        contact_phone: data.contact_phone.trim() || null,
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Profile">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field className="sm:col-span-2">
                            <FieldLabel htmlFor="prof-name">
                                Property name
                            </FieldLabel>
                            <Input
                                id="prof-name"
                                disabled={!editable}
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                            />
                            <InputError message={form.errors.name} />
                        </Field>
                        <Field className="sm:col-span-2">
                            <FieldLabel htmlFor="prof-about">About</FieldLabel>
                            <Textarea
                                id="prof-about"
                                rows={3}
                                disabled={!editable}
                                value={form.data.about}
                                onChange={(e) =>
                                    form.setData('about', e.target.value)
                                }
                            />
                            <InputError message={form.errors.about} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="prof-email">
                                Contact email
                            </FieldLabel>
                            <Input
                                id="prof-email"
                                type="email"
                                disabled={!editable}
                                value={form.data.contact_email}
                                onChange={(e) =>
                                    form.setData(
                                        'contact_email',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.contact_email} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="prof-phone">
                                Contact phone
                            </FieldLabel>
                            <Input
                                id="prof-phone"
                                type="tel"
                                disabled={!editable}
                                value={form.data.contact_phone}
                                onChange={(e) =>
                                    form.setData(
                                        'contact_phone',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.contact_phone} />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Address">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field className="sm:col-span-2">
                            <FieldLabel htmlFor="prof-addr1">
                                Address line 1
                            </FieldLabel>
                            <Input
                                id="prof-addr1"
                                disabled={!editable}
                                value={form.data.address_line1}
                                onChange={(e) =>
                                    form.setData(
                                        'address_line1',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.address_line1} />
                        </Field>
                        <Field className="sm:col-span-2">
                            <FieldLabel htmlFor="prof-addr2">
                                Address line 2
                            </FieldLabel>
                            <Input
                                id="prof-addr2"
                                disabled={!editable}
                                value={form.data.address_line2}
                                onChange={(e) =>
                                    form.setData(
                                        'address_line2',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.address_line2} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="prof-city">City</FieldLabel>
                            <Input
                                id="prof-city"
                                disabled={!editable}
                                value={form.data.city}
                                onChange={(e) =>
                                    form.setData('city', e.target.value)
                                }
                            />
                            <InputError message={form.errors.city} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="prof-state">
                                State / region
                            </FieldLabel>
                            <Input
                                id="prof-state"
                                disabled={!editable}
                                value={form.data.state_code}
                                onChange={(e) =>
                                    form.setData('state_code', e.target.value)
                                }
                            />
                            <InputError message={form.errors.state_code} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="prof-postal">
                                Postal code
                            </FieldLabel>
                            <Input
                                id="prof-postal"
                                disabled={!editable}
                                value={form.data.postal_code}
                                onChange={(e) =>
                                    form.setData('postal_code', e.target.value)
                                }
                            />
                            <InputError message={form.errors.postal_code} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="prof-country">
                                Country code (ISO 2)
                            </FieldLabel>
                            <Input
                                id="prof-country"
                                maxLength={2}
                                disabled={!editable || countryLocked}
                                value={form.data.country_code}
                                onChange={(e) =>
                                    form.setData(
                                        'country_code',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                            />
                            <InputError message={form.errors.country_code} />
                        </Field>
                    </div>
                </FormSection>

                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
