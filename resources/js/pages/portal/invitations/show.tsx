import { Head, router, setLayoutProps, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import PasswordInput from '@/components/password-input';
import { Label } from '@/components/ui/label';
import { accept, decline } from '@/routes/portal/invitations';

type Props = {
    token: string;
    email: string;
    companyName: string;
    propertyName: string;
    needsPassword: boolean;
    signedIn: boolean;
};

export default function PortalInvitationShow({
    token,
    email,
    companyName,
    propertyName,
    needsPassword,
    signedIn,
}: Props) {
    const form = useForm({
        password: '',
        password_confirmation: '',
    });
    const [declining, setDeclining] = useState(false);

    function submitAccept(e: React.FormEvent) {
        e.preventDefault();
        form.submit(accept(token));
    }

    function handleDecline() {
        setDeclining(true);
        router.post(
            decline.url(token),
            {},
            { onFinish: () => setDeclining(false) },
        );
    }

    const invitationError = (form.errors as Record<string, string>).invitation;

    setLayoutProps({
        title: `Join ${propertyName}`,
        description: `${companyName} invited ${email} to the corporate booking portal.`,
    });

    return (
        <>
            <Head title="Company portal invitation" />
            <form onSubmit={submitAccept} className="grid gap-4">
                <InputError message={invitationError} />
                {needsPassword && (
                    <>
                        <div className="grid gap-1.5">
                            <Label htmlFor="portal-password">
                                Choose a password
                            </Label>
                            <PasswordInput
                                id="portal-password"
                                toggleTabIndex={0}
                                autoComplete="new-password"
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                                required
                            />
                            <InputError message={form.errors.password} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="portal-password-confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="portal-password-confirmation"
                                toggleTabIndex={0}
                                autoComplete="new-password"
                                value={form.data.password_confirmation}
                                onChange={(e) =>
                                    form.setData(
                                        'password_confirmation',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={form.errors.password_confirmation}
                            />
                        </div>
                    </>
                )}
                {!needsPassword && !signedIn && (
                    <p className="text-sm text-muted-foreground">
                        You will be asked to sign in with your existing account
                        before completing acceptance.
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        className="flex-1"
                        disabled={form.processing || declining}
                    >
                        {form.processing ? 'Accepting…' : 'Accept invitation'}
                    </Button>
                    <ConfirmButton
                        type="button"
                        variant="outline"
                        disabled={form.processing || declining}
                        title="Decline this invitation?"
                        description={`You will not be linked to ${companyName} at ${propertyName}.`}
                        confirmLabel="Decline"
                        onConfirm={handleDecline}
                    >
                        Decline
                    </ConfirmButton>
                </div>
            </form>
        </>
    );
}
