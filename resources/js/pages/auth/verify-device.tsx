import { Head, setLayoutProps } from '@inertiajs/react';
import DeviceVerificationForm from '@/features/auth/device-verification-form';

export default function VerifyDevice({
    email,
    resendInSeconds,
}: App.Data.Accounts.DeviceVerificationData) {
    setLayoutProps({
        title: 'Verify this device',
        description: `We sent a 6-digit code to ${email}. Enter it below to finish signing in.`,
    });

    return (
        <>
            <Head title="Verify device" />
            <DeviceVerificationForm resendInSeconds={resendInSeconds} />
        </>
    );
}
