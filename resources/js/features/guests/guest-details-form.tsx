import { Contact, IdCard, MapPin, Tags, UserRound } from 'lucide-react';
import { useState } from 'react';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import {
    DuplicateWarning,
    type MatchCriteria,
} from '@/features/guests/duplicate-warning';
import { Field } from '@/features/guests/field';
import { MyKadScanner } from '@/features/guests/mykad';
import { SectionCard } from '@/features/guests/section-card';
import { TagInput } from '@/features/guests/tag-input';
import {
    useGuestForm,
    type GuestField,
} from '@/features/guests/use-guest-form';

export type GuestFormOptions = {
    countries: EnumOption[];
    genders: EnumOption[];
    locales: EnumOption[];
    tags: App.Data.Guests.TagData[];
};

type TextKey = Exclude<GuestField, 'tags' | 'identity_photo'>;

export function GuestDetailsForm({
    property,
    guest,
    options,
    identity,
}: {
    property: string;
    guest: App.Data.Guests.GuestData;
    options: GuestFormOptions;
    /** Null when the user may not see ID documents. */
    identity: {
        types: EnumOption[];
        documents: App.Data.Guests.GuestIdentityDocumentData[];
    } | null;
}) {
    const { form, unsaved, saved, save, fill } = useGuestForm(
        property,
        guest,
        identity?.documents ?? null,
    );
    const [criteria, setCriteria] = useState<MatchCriteria>({});
    const data = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    const text = (
        key: TextKey,
        label: string,
        props: React.ComponentProps<typeof Input> = {},
        className?: string,
        hint?: string,
    ) => (
        <Field
            label={label}
            hint={hint}
            error={errors[key]}
            className={className}
        >
            <Input
                autoComplete="off"
                {...props}
                value={data[key]}
                aria-invalid={!!errors[key]}
                onChange={(event) => form.setData(key, event.target.value)}
            />
        </Field>
    );
    const country = (
        key: 'nationality_code' | 'country_code',
        label: string,
    ) => (
        <Field label={label} error={errors[key]}>
            <Combobox
                label={label}
                placeholder="Choose a country"
                options={options.countries}
                value={data[key]}
                onValueChange={(value) => form.setData(key, value)}
            />
        </Field>
    );
    const select = (
        key: 'gender' | 'preferred_locale',
        label: string,
        choices: EnumOption[],
    ) => (
        <Field label={label} error={errors[key]}>
            <EnumSelect
                aria-label={label}
                options={[{ value: 'none', label: 'Not set' }, ...choices]}
                value={data[key] || 'none'}
                onValueChange={(value) =>
                    form.setData(key, value === 'none' ? '' : value)
                }
            />
        </Field>
    );
    const section = (
        title: string,
        description: string,
        icon: typeof Contact,
        children: React.ReactNode,
    ) => (
        <SectionCard
            title={title}
            description={description}
            icon={icon}
            className="grid gap-4 sm:grid-cols-2"
        >
            {children}
        </SectionCard>
    );
    const wide = 'sm:col-span-2';

    return (
        <form
            className="grid min-w-0 gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                save(
                    () => {},
                    () => {},
                );
            }}
        >
            <DuplicateWarning property={property} criteria={criteria} />
            <div className="grid items-start gap-4 xl:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <div
                        onBlur={() =>
                            form.isDirty &&
                            setCriteria({
                                name: data.full_name,
                                email: data.email,
                                phone: data.phone,
                                date_of_birth: data.date_of_birth,
                                exclude_guest_id: guest.id,
                            })
                        }
                    >
                        {section(
                            'Contact',
                            'How to reach the guest.',
                            Contact,
                            <>
                                {text(
                                    'full_name',
                                    'Full name',
                                    {
                                        required: true,
                                        maxLength: 150,
                                        placeholder:
                                            'e.g. Nur Aisyah binti Rahman',
                                    },
                                    wide,
                                )}
                                {text(
                                    'phone',
                                    'Phone',
                                    {
                                        type: 'tel',
                                        maxLength: 30,
                                        placeholder: 'e.g. +60 12-345 6789',
                                    },
                                    wide,
                                    'Without a country code it is read as a local number.',
                                )}
                                {text(
                                    'email',
                                    'Email',
                                    {
                                        type: 'email',
                                        maxLength: 255,
                                        placeholder: 'e.g. name@example.com',
                                    },
                                    wide,
                                )}
                            </>,
                        )}
                    </div>
                    {section(
                        'Personal',
                        'Used for registration and messages.',
                        UserRound,
                        <>
                            {country('nationality_code', 'Nationality')}
                            {text('date_of_birth', 'Date of birth', {
                                type: 'date',
                            })}
                            {select('gender', 'Gender', options.genders)}
                            {select(
                                'preferred_locale',
                                'Preferred language',
                                options.locales,
                            )}
                        </>,
                    )}
                    {section(
                        'Tags',
                        'Short labels to find and group guests.',
                        Tags,
                        <div className={wide}>
                            <TagInput
                                value={data.tags}
                                suggestions={options.tags.map(
                                    (tag) => tag.name,
                                )}
                                onChange={(tags) => form.setData('tags', tags)}
                            />
                            <InputError
                                message={errors.tags ?? errors['tags.0']}
                            />
                        </div>,
                    )}
                </div>
                <div className="grid min-w-0 gap-4">
                    {section(
                        'IC or passport',
                        identity
                            ? 'Scans are added on the ID documents tab.'
                            : 'A card scan fills in the details.',
                        IdCard,
                        <>
                            {identity && (
                                <>
                                    <Field
                                        label="Document type"
                                        error={errors.identity_type}
                                    >
                                        <EnumSelect
                                            aria-label="Document type"
                                            options={identity.types}
                                            value={data.identity_type}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'identity_type',
                                                    value,
                                                )
                                            }
                                        />
                                    </Field>
                                    {text(
                                        'identity_number',
                                        'Number',
                                        {
                                            maxLength: 40,
                                            placeholder:
                                                'IC or passport number',
                                        },
                                        undefined,
                                        saved
                                            ? `Saved: ${saved.maskedNumber}. Type only to replace it.`
                                            : undefined,
                                    )}
                                </>
                            )}
                            <div className={wide}>
                                <MyKadScanner onScan={fill} />
                            </div>
                        </>,
                    )}
                    {section(
                        'Address',
                        'Home or billing address.',
                        MapPin,
                        <>
                            {text(
                                'address_line1',
                                'Address line 1',
                                {
                                    maxLength: 150,
                                    placeholder: 'e.g. 12 Jalan Gaya',
                                },
                                wide,
                            )}
                            {text(
                                'address_line2',
                                'Address line 2',
                                {
                                    maxLength: 150,
                                    placeholder:
                                        'Unit, building or area (optional)',
                                },
                                wide,
                            )}
                            {text('city', 'City', {
                                maxLength: 100,
                                placeholder: 'e.g. Kota Kinabalu',
                            })}
                            {text('postal_code', 'Postal code', {
                                maxLength: 20,
                                placeholder: 'e.g. 88000',
                            })}
                            {text('state', 'State', {
                                maxLength: 100,
                                placeholder: 'e.g. Sabah',
                            })}
                            {country('country_code', 'Country')}
                        </>,
                    )}
                </div>
            </div>
            {form.isDirty && (
                <div className="sticky bottom-0 z-10">
                    <SaveBar
                        processing={form.processing}
                        onCancel={() => {
                            form.reset();
                            form.clearErrors();
                        }}
                    />
                </div>
            )}
            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </form>
    );
}
