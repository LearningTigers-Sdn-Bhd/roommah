import { SelectBox } from '@/components/app/select-box';
import { useState } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import InputError from '@/components/app/input-error';
import { information, refundRequest } from '@/routes/self-check-in';
import { store } from '@/routes/self-check-in/requests';
import { useGuestRequest } from '@/hooks/use-guest-request';
type Info = {
    name: string;
    about: string | null;
    phone: string | null;
    email: string | null;
    checkInTime: string;
    checkOutTime: string;
    wifi: { ssid: string; password: string | null }[];
};
export function StayServices({ property }: { property: string }) {
    const { send, pending, message, errors } = useGuestRequest();
    const [info, setInfo] = useState<Info>();
    const [sent, setSent] = useState(false);
    return (
        <Card className="gap-4 p-5">
            <h2 className="text-xl font-semibold">During your stay</h2>
            <Button
                variant="outline"
                disabled={pending}
                onClick={async () =>
                    setInfo(
                        info
                            ? undefined
                            : await send<Info>(information(property)),
                    )
                }
            >
                {info ? 'Hide details' : 'Hotel information and Wi-Fi'}
            </Button>
            {info && (
                <div className="grid gap-2 rounded-xl bg-muted p-4">
                    <p>{info.about}</p>
                    <p>
                        Check-in {info.checkInTime} · Check-out{' '}
                        {info.checkOutTime}
                    </p>
                    <p>
                        {info.phone} {info.email}
                    </p>
                    {info.wifi.length === 0 && (
                        <p>Ask the front desk for Wi-Fi details.</p>
                    )}
                    {info.wifi.map((w) => (
                        <div key={w.ssid}>
                            <strong>{w.ssid}</strong>
                            <p className="whitespace-pre-wrap">
                                {w.password ?? 'Open network'}
                            </p>
                        </div>
                    ))}
                </div>
            )}
            <form
                autoComplete="off"
                onChange={() => setSent(false)}
                onSubmit={async (e) => {
                    e.preventDefault();
                    const form = e.currentTarget;
                    const { type, details } = Object.fromEntries(
                        new FormData(form),
                    );
                    const refund = type === 'refund';
                    if (
                        refund &&
                        !window.confirm(
                            'Ask the front desk to review a refund? This does not issue money.',
                        )
                    )
                        return;
                    setSent(false);
                    if (
                        await send(
                            refund ? refundRequest(property) : store(property),
                            refund ? { details } : { type, details },
                        )
                    ) {
                        form.reset();
                        setSent(true);
                    }
                }}
            >
                <fieldset className="grid min-w-0 gap-3" disabled={pending}>
                    <label className="grid gap-2">
                        How can we help?
                        <SelectBox
                            className="rounded-md border bg-background px-3"
                            name="type"
                        >
                            <option value="housekeeping">Housekeeping</option>
                            <option value="maintenance">Maintenance</option>
                            <option value="complaint">Complaint</option>
                            <option value="refund">
                                Request a refund review
                            </option>
                            <option value="other">Other</option>
                        </SelectBox>
                    </label>
                    <label className="grid gap-2">
                        Details (no card numbers or PINs)
                        <Textarea name="details" required maxLength={500} />
                        <InputError message={errors.details?.[0]} />
                    </label>
                    <Button>Send to front desk</Button>
                    {sent && (
                        <p role="status">Request sent to the front desk.</p>
                    )}
                    <InputError role="alert" message={message} />
                </fieldset>
            </form>
        </Card>
    );
}
