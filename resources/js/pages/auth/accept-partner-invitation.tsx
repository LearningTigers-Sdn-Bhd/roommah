import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import InvitationAcceptForm from '@/features/auth/invitation-accept-form';
import { extractInvitationToken } from '@/features/auth/invitation-token';
import { accept } from '@/routes/partner-invitations';

type Props = {
    partnerName: string;
    email: string;
};

export default function AcceptPartnerInvitation({ partnerName, email }: Props) {
    const { url } = usePage();
    const token = extractInvitationToken(url);

    setLayoutProps({
        title: 'Accept partner invitation',
        description: `Set up your account for ${partnerName}.`,
    });

    return (
        <>
            <Head title="Accept partner invitation" />
            <InvitationAcceptForm
                email={email}
                action={accept.form(token)}
                submitLabel="Create partner account"
                contextItems={[{ label: 'Partner', value: partnerName }]}
            />
        </>
    );
}
