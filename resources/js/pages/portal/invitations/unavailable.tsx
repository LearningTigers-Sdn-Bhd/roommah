import { Head } from '@inertiajs/react';
import InvitationUnavailableNotice from '@/features/auth/invitation-unavailable-notice';

export default function PortalInvitationUnavailable() {
    return (
        <>
            <Head title="Invitation unavailable" />
            <InvitationUnavailableNotice message="Contact the property team to request a new invitation link." />
        </>
    );
}

PortalInvitationUnavailable.layout = {
    title: 'Invitation unavailable',
    description:
        'This company portal invitation link has expired, been used or was declined.',
};
