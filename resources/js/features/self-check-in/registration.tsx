import { SelectBox } from '@/components/app/select-box';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import InputError from '@/components/app/input-error';
import { details, identity, show } from '@/routes/self-check-in/registration';
import { GuestField } from './guest-field';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { SignCard } from './sign-card';
type RegistrationData = App.Data.SelfCheckIn.GuestRegistrationData;
const profile = [
    ['full_name', 'Full name'],
    ['nationality_code', 'Nationality', 'nationality'],
    ['date_of_birth', 'Date of birth'],
    ['gender', 'Gender'],
    ['phone', 'Phone'],
    ['address_line1', 'Street address', 'address'],
    ['address_line2', 'Address line 2', 'address'],
    ['city', 'City', 'address'],
    ['state', 'State or region', 'address'],
    ['postal_code', 'Postal code', 'address'],
    ['country_code', 'Country', 'address'],
    ['vehicle_plate', 'Vehicle plate'],
    ['remarks', 'Remarks'],
];
export function Registration({ property }: { property: string }) {
    const [card, setCard] = useState<RegistrationData>();
    const [myKad, setMyKad] = useState(false);
    const { send, pending, errors, message } = useGuestRequest();
    const [notice, setNotice] = useState('');
    async function load(locale?: string) {
        const result = await send<RegistrationData>(
            show(property, { query: { locale } }),
        );
        if (result) setCard(result);
    }
    const fields = card?.fields ?? {};
    return (
        <Card className="gap-4 p-5">
            <h2 className="text-xl font-semibold">Guest registration</h2>
            {!card ? (
                <Button
                    onClick={() => load()}
                    variant="outline"
                    disabled={pending}
                >
                    {pending ? 'Loading…' : 'Review registration'}
                </Button>
            ) : card.primarySigned ? (
                <p role="status">Registration signed.</p>
            ) : (
                <>
                    <form
                        autoComplete="off"
                        onSubmit={async (e) => {
                            e.preventDefault();
                            setNotice('');
                            const data = Object.fromEntries(
                                [...new FormData(e.currentTarget)].filter(
                                    ([, value]) => value !== '',
                                ),
                            );
                            const result = await send<RegistrationData>(
                                details(property),
                                data,
                            );
                            if (result) {
                                setCard(result);
                                setNotice('Guest details saved.');
                            }
                        }}
                    >
                        <fieldset
                            disabled={pending}
                            className="grid min-w-0 gap-4 sm:grid-cols-2"
                        >
                            <legend className="mb-3 font-semibold">
                                1. Your details
                            </legend>
                            {profile.map(
                                ([name, label, group = name]) =>
                                    fields[group] !== 'hidden' && (
                                        <GuestField
                                            key={name}
                                            name={name}
                                            label={label}
                                            required={
                                                fields[group] === 'required' &&
                                                (group !== 'address' ||
                                                    name === 'address_line1')
                                            }
                                            type={
                                                name === 'date_of_birth'
                                                    ? 'date'
                                                    : name === 'phone'
                                                      ? 'tel'
                                                      : 'text'
                                            }
                                            choices={
                                                [
                                                    'nationality_code',
                                                    'country_code',
                                                ].includes(name)
                                                    ? 'countries'
                                                    : name === 'gender'
                                                      ? [
                                                            {
                                                                value: 'female',
                                                                label: 'Female',
                                                            },
                                                            {
                                                                value: 'male',
                                                                label: 'Male',
                                                            },
                                                        ]
                                                      : undefined
                                            }
                                            errors={errors}
                                        />
                                    ),
                            )}
                            <Button className="sm:col-span-2">
                                Save details
                            </Button>
                        </fieldset>
                    </form>
                    {fields.identity_document !== 'hidden' && (
                        <form
                            autoComplete="off"
                            className="border-t pt-4"
                            onSubmit={async (e) => {
                                e.preventDefault();
                                setNotice('');
                                const form = e.currentTarget;
                                const data = new FormData(form);
                                for (const [key, value] of data)
                                    if (value instanceof File && !value.size)
                                        data.delete(key);
                                const result = await send<RegistrationData>(
                                    identity(property),
                                    data,
                                );
                                if (result) {
                                    setCard(result);
                                    form.reset();
                                    setMyKad(false);
                                    setNotice('Document submitted.');
                                }
                            }}
                        >
                            <fieldset
                                disabled={pending}
                                className="grid min-w-0 gap-4"
                            >
                                <legend className="mb-3 font-semibold">
                                    2. Identification{' '}
                                    {card.identityPhotoRequired
                                        ? card.identityReady
                                            ? '· received'
                                            : '· required'
                                        : '· optional'}
                                </legend>
                                <label className="grid gap-2">
                                    Document type
                                    <SelectBox
                                        name="type"
                                        className="rounded-md border bg-background px-3"
                                        onChange={(e) =>
                                            setMyKad(e.target.value === 'mykad')
                                        }
                                    >
                                        <option value="passport">
                                            Passport
                                        </option>
                                        <option value="mykad">MyKad</option>
                                        <option value="other">Other</option>
                                    </SelectBox>
                                </label>
                                <GuestField
                                    label="Document number"
                                    name="number"
                                    required
                                    errors={errors}
                                />
                                {!myKad && (
                                    <>
                                        <GuestField
                                            label="Issuing country"
                                            name="issuing_country_code"
                                            choices="countries"
                                            errors={errors}
                                        />
                                        <GuestField
                                            label="Expiry date"
                                            type="date"
                                            name="expires_on"
                                            errors={errors}
                                        />
                                    </>
                                )}
                                <p className="text-muted-foreground">
                                    JPEG, PNG or WebP, up to 5 MB per side. Use
                                    a clear photo without glare.
                                </p>
                                {['front', 'back'].map((side) => (
                                    <GuestField
                                        key={side}
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        name={side + '_scan'}
                                        label={
                                            side === 'front'
                                                ? 'Front photo'
                                                : 'Back photo'
                                        }
                                        required={
                                            card.identityPhotoRequired &&
                                            !card.identityReady &&
                                            (myKad || side === 'front')
                                        }
                                        errors={errors}
                                    />
                                ))}
                                <Button>Submit document</Button>
                            </fieldset>
                        </form>
                    )}
                    {notice && <p role="status">{notice}</p>}
                    {card.terms && (
                        <SignCard
                            key={card.terms.id + card.terms.locale}
                            property={property}
                            terms={card.terms}
                            marketing={fields.marketing_consent !== 'hidden'}
                            disabled={pending || !card.identityReady}
                            onSigned={setCard}
                            onLanguage={load}
                        />
                    )}
                </>
            )}
            {card?.staffHelpRequired && (
                <p role="status">
                    The front desk needs to help complete this registration.
                    Please contact them before check-in.
                </p>
            )}
            <InputError role="alert" message={message} />
        </Card>
    );
}
