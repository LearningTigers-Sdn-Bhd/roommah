import { Head } from '@inertiajs/react';
import InvitationUnavailableNotice from '@/features/auth/invitation-unavailable-notice';

export default function InvitationUnavailable() {
    return (
        <>
            <Head title="Invitation unavailable" />
            <InvitationUnavailableNotice fallbackMessage="This invitation link is invalid or has expired. Ask your property manager for a new invitation." />
        </>
    );
}

InvitationUnavailable.layout = {
    title: 'Invitation unavailable',
    description: 'This invitation link can no longer be used.',
};
