import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { issue, revoke } from '@/routes/reservations/units/self-check-in';
import { useGuestRequest } from '@/hooks/use-guest-request';
export function StayLink({
    reservation,
    unit,
}: {
    reservation: number;
    unit: number;
}) {
    const { propertyFeatures } = usePage().props;
    const { property, editable } = useSetupAccess(
        'registration-card.send-link',
    );
    const { send, pending, message } = useGuestRequest();
    const [notice, setNotice] = useState('');
    if (
        !editable ||
        !propertyFeatures?.selfCheckIn ||
        property?.status !== 'live'
    )
        return null;
    const args = { property: property.code, reservation, unit };
    return (
        <div className="flex flex-wrap items-center gap-2">
            <ConfirmButton
                variant="outline"
                size="sm"
                disabled={pending}
                title="Send a private stay link?"
                description="Email the booking contact a new single-use link. Older links and sessions for this unit will stop working."
                confirmLabel="Send link"
                onConfirm={async () => {
                    setNotice('');
                    if (await send(issue(args))) setNotice('Stay link sent.');
                }}
            >
                Send stay link
            </ConfirmButton>
            <ConfirmButton
                size="sm"
                variant="ghost"
                disabled={pending}
                title="Revoke access?"
                description="The guest will lose access to this stay and any outstanding links."
                confirmLabel="Revoke access"
                onConfirm={async () => {
                    setNotice('');
                    if (await send(revoke(args)))
                        setNotice('Stay access revoked.');
                }}
            >
                Revoke stay access
            </ConfirmButton>
            <InputError role="alert" message={message} />
            <span role="status">{notice}</span>
        </div>
    );
}
