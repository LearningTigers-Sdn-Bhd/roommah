import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { checkout, entry } from '@/routes/self-check-in';
import { useGuestRequest } from '@/hooks/use-guest-request';
export function Departure({ property }: { property: string }) {
    const { send, pending, message } = useGuestRequest();
    return (
        <>
            <ConfirmButton
                disabled={pending}
                title="End this stay?"
                description="Save your receipts and collect your belongings first. You will lose online access and your door PIN."
                confirmLabel="Check out"
                onConfirm={async () => {
                    if (await send(checkout(property))) {
                        window.alert(
                            'Checked out. Thank you for staying with us.',
                        );
                        location.replace(entry.url(property));
                    }
                }}
            >
                Check out
            </ConfirmButton>
            <InputError role="alert" message={message} />
        </>
    );
}
