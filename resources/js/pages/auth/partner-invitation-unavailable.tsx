import { Head } from '@inertiajs/react';
import InvitationUnavailableNotice from '@/features/auth/invitation-unavailable-notice';

export default function PartnerInvitationUnavailable() {
    return (
        <>
            <Head title="Invitation unavailable" />
            <InvitationUnavailableNotice fallbackMessage="This invitation is unavailable. Ask Roommah support for a new link." />
        </>
    );
}

PartnerInvitationUnavailable.layout = {
    title: 'Invitation unavailable',
    description: 'This partner invitation link can no longer be used.',
};
