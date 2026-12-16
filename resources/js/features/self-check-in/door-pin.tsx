import { useState, useEffect } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import InputError from '@/components/app/input-error';
import { DateText } from '@/components/app/date-text';
import { pin } from '@/routes/self-check-in';
import { retry } from '@/routes/self-check-in/pin';
import { useGuestRequest } from '@/hooks/use-guest-request';
export function DoorPin({ property }: { property: string }) {
    const [value, setValue] = useState<App.Data.SelfCheckIn.GuestPinData>();
    const { send, pending, message } = useGuestRequest();
    useEffect(() => {
        if (!value) return;
        const hide = () => setValue(undefined);
        const timer = setTimeout(hide, 30000);
        document.addEventListener('visibilitychange', hide);
        return () => {
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', hide);
        };
    }, [value]);
    return (
        <Card className="gap-3 p-5">
            <h2 className="text-xl font-semibold">Room access</h2>
            {value?.status === 'ready' && value.code ? (
                <>
                    <p>Room {value.roomNumber} · Keep this PIN private</p>
                    <strong className="text-center text-3xl tracking-widest tabular-nums">
                        {value.code}
                    </strong>
                    {value.validUntil && (
                        <p>
                            Valid until <DateText value={value.validUntil} />
                        </p>
                    )}
                    <Button
                        variant="outline"
                        onClick={() => setValue(undefined)}
                    >
                        Hide PIN
                    </Button>
                </>
            ) : (
                <>
                    {value && (
                        <p role="status">
                            {value.status === 'pending'
                                ? 'Your PIN is being prepared. Check again shortly.'
                                : 'PIN unavailable. Check your registration and bill or ask the front desk.'}
                        </p>
                    )}
                    <Button
                        disabled={pending}
                        onClick={async () => {
                            const result =
                                await send<App.Data.SelfCheckIn.GuestPinData>(
                                    pin(property),
                                );
                            if (!document.hidden) setValue(result);
                        }}
                    >
                        {pending ? 'Checking…' : 'Show door PIN'}
                    </Button>
                    {value?.retryable && (
                        <Button
                            disabled={pending}
                            variant="outline"
                            onClick={async () => {
                                if (await send(retry(property)))
                                    setValue({
                                        ...value,
                                        status: 'pending',
                                        retryable: false,
                                    });
                            }}
                        >
                            Retry PIN request
                        </Button>
                    )}
                </>
            )}
            <InputError role="alert" message={message} />
        </Card>
    );
}
