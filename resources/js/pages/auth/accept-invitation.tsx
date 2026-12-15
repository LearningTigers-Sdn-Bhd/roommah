import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import InvitationAcceptForm from '@/features/auth/invitation-accept-form';
import { extractInvitationToken } from '@/features/auth/invitation-token';
import { accept } from '@/routes/invitations';

type Props = {
    email: string;
    propertyName: string;
    roleName: string;
};

export default function AcceptInvitation({
    email,
    propertyName,
    roleName,
}: Props) {
    const { url } = usePage();
    const token = extractInvitationToken(url);

    setLayoutProps({
        title: 'Accept invitation',
        description: `Set up your account to join ${propertyName}.`,
    });

    return (
        <>
            <Head title="Accept invitation" />
            <InvitationAcceptForm
                email={email}
                action={accept.form(token)}
                submitLabel="Create account"
                contextItems={[
                    { label: 'Property', value: propertyName },
                    { label: 'Role', value: roleName },
                ]}
            />
        </>
    );
}
