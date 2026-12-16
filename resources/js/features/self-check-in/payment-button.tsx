import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import InputError from '@/components/app/input-error';
import { start, confirm } from '@/routes/self-check-in/payment';
import { payment } from '@/routes/self-check-in/walk-in';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { pay, type Order } from './curlec';
export function PaymentButton({
    walkIn,
    onPaid,
    disabled,
}: {
    walkIn?: boolean;
    onPaid: () => void;
    disabled: boolean;
}) {
    const { property } = usePage<{
        property: App.Data.SelfCheckIn.GuestPropertyData;
    }>().props;
    const { send, message, setMessage } = useGuestRequest();
    const [busy, setBusy] = useState(false);
    const [submitted, setSubmitted] = useState(false);
    async function begin() {
        if (busy || submitted) return;
        setBusy(true);
        try {
            const order = await send<Order>(
                (walkIn ? payment : start)(property.code),
            );
            if (!order) return;
            const response = await pay(order, property.name);
            if (!response) {
                setMessage(
                    'Checkout closed. Check the latest status before paying again.',
                );
                return;
            }
            setSubmitted(true);
            if (walkIn) {
                onPaid();
                return;
            }
            const confirmed = await send<{ paid: boolean }>(
                confirm(property.code),
                {
                    order_id: order.orderId,
                    payment_id: response.razorpay_payment_id,
                    signature: response.razorpay_signature,
                },
            );
            if (confirmed?.paid) onPaid();
        } catch {
            setMessage(
                'Unable to open secure payment. Check your connection or ask the front desk.',
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <div className="grid gap-2">
            <Button disabled={busy || disabled || submitted} onClick={begin}>
                {busy ? 'Waiting for checkout…' : 'Review and pay with Curlec'}
            </Button>
            {submitted && (
                <p role="status">
                    Payment submitted. Check the latest status before making
                    another payment.
                </p>
            )}
            <InputError role="alert" message={message} />
        </div>
    );
}
