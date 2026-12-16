import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { wifi } from '@/routes/property/settings/self-check-in';
import { entry } from '@/routes/self-check-in';
import { GuestField } from './guest-field';
import { useGuestRequest } from '@/hooks/use-guest-request';
export function WifiSettings() {
    const { propertyFeatures } = usePage().props;
    const { property, editable } = useSetupAccess('settings.manage');
    const { send, pending, message, errors } = useGuestRequest();
    const [saved, setSaved] = useState(false);
    if (
        !editable ||
        !propertyFeatures?.selfCheckIn ||
        property?.status !== 'live'
    )
        return null;
    return (
        <form
            autoComplete="off"
            className="grid gap-4 rounded-xl border p-5"
            onChange={() => setSaved(false)}
            onSubmit={async (e) => {
                e.preventDefault();
                const form = e.currentTarget;
                const data = new FormData(form);
                if (
                    !window.confirm(
                        'Replace the network settings for this name? A blank password removes the current password.',
                    )
                )
                    return;
                setSaved(false);
                if (
                    await send(wifi(property.code), {
                        ssid: data.get('ssid'),
                        password: data.get('password'),
                        active: data.has('active'),
                    })
                ) {
                    form.reset();
                    setSaved(true);
                }
            }}
        >
            <FormSection
                title="Self check-in and guest Wi-Fi"
                description="Enter an exact network name to add or replace it. Use a blank password only for an open network."
            >
                <a
                    className="underline"
                    href={entry.url(property.code)}
                    target="_blank"
                    rel="noreferrer"
                >
                    Open guest entry page
                </a>
                <GuestField
                    label="Network name (SSID)"
                    name="ssid"
                    required
                    maxLength={32}
                    errors={errors}
                />
                <GuestField
                    label="Network password"
                    name="password"
                    type="password"
                    autoComplete="new-password"
                    maxLength={128}
                    errors={errors}
                />
                <label>
                    <input type="checkbox" name="active" defaultChecked /> Show
                    to checked-in guests
                </label>
                <Button className="w-fit" disabled={pending}>
                    Save Wi-Fi network
                </Button>
                <InputError role="alert" message={message} />
                {saved && <p role="status">Network saved.</p>}
            </FormSection>
        </form>
    );
}
