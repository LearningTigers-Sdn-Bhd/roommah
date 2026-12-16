import { useState } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { eligibility, checkIn } from '@/routes/self-check-in';
import { useGuestRequest } from '@/hooks/use-guest-request';
const reasons: Record<string, string> = {
    arrival_too_early:
        'Your arrival window has not opened. Try at your check-in time.',
    arrival_too_late:
        'The arrival window has ended. Ask the front desk for help.',
    business_date_closed:
        'Check-in is temporarily closed. Please contact the front desk.',
    registration_card_required:
        'Complete registration for all guests or contact the front desk.',
    identity_required: 'Submit your identification in Guest registration.',
    nationality_required: 'Add your nationality in Guest registration.',
    payment_required: 'Make the required arrival payment under Your bill.',
    room_not_ready:
        'Your room is not ready. Try again later or contact the front desk.',
};
export function Arrival({ property }: { property: string }) {
    const { send, pending, message } = useGuestRequest();
    const [status, setStatus] = useState<{
        eligible: boolean;
        reason: string | null;
    }>();
    return (
        <Card className="gap-3 p-5">
            <h2 className="text-xl font-semibold">Check in</h2>
            <Button
                disabled={pending}
                variant="outline"
                onClick={async () =>
                    setStatus(
                        await send<{
                            eligible: boolean;
                            reason: string | null;
                        }>(eligibility(property)),
                    )
                }
            >
                {pending ? 'Checking…' : 'Check readiness'}
            </Button>
            {status?.eligible ? (
                <ConfirmButton
                    title="Check in now?"
                    description="Confirm that you have arrived and are ready to start your stay."
                    confirmLabel="Check in"
                    disabled={pending}
                    onConfirm={async () => {
                        if (await send(checkIn(property))) location.reload();
                        else setStatus(undefined);
                    }}
                >
                    Check in now
                </ConfirmButton>
            ) : (
                status?.reason && (
                    <p role="status">
                        {reasons[status.reason] ??
                            'Please ask the front desk to help you check in.'}
                    </p>
                )
            )}
            <InputError role="alert" message={message} />
        </Card>
    );
}
