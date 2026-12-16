import { Head } from '@inertiajs/react';
import InvitationUnavailableNotice from '@/features/auth/invitation-unavailable-notice';

export default function OwnerInvitationUnavailable() {
    return (
        <>
            <Head title="Invitation unavailable" />
            <InvitationUnavailableNotice message="Contact the property team to request a new invitation link." />
        </>
    );
}

OwnerInvitationUnavailable.layout = {
    title: 'Invitation unavailable',
    description:
        'This owner invitation link has expired, been used or was revoked.',
};
