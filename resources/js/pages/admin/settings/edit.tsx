import { usePage } from '@inertiajs/react';
import { PlatformSettingsForm } from '@/features/admin/platform-settings-form';
import { SettingsLayout } from '@/features/admin/settings-layout';

export default function Settings({
    settings,
}: {
    settings: App.Data.Platform.PlatformSettingsData;
}) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);

    return (
        <SettingsLayout
            section="general"
            description="Choose how properties go live and where new uploads are stored."
        >
            <PlatformSettingsForm settings={settings} locked={locked} />
        </SettingsLayout>
    );
}
