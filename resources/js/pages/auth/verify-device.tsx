import { Head, setLayoutProps } from '@inertiajs/react';
import DeviceVerificationForm from '@/features/auth/device-verification-form';

export default function VerifyDevice({
    email,
    resendInSeconds,
    initialPassword = false,
}: App.Data.Accounts.DeviceVerificationData & { initialPassword?: boolean }) {
    setLayoutProps({
        title: initialPassword ? 'Finish account setup' : 'Verify this device',
        description: initialPassword
            ? `Enter the code sent to ${email} and replace your initial password.`
            : `We sent a 6-digit code to ${email}. Enter it below to finish signing in.`,
    });

    return (
        <>
            <Head title="Verify device" />
            <DeviceVerificationForm
                initialPassword={initialPassword}
                resendInSeconds={resendInSeconds}
            />
        </>
    );
}
