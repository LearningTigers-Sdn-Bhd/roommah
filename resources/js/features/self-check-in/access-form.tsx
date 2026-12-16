import { useEffect } from 'react';
import { ArrowRight } from 'lucide-react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { access, stay } from '@/routes/self-check-in';
import { GuestField } from './guest-field';
import { useGuestRequest } from '@/hooks/use-guest-request';
export function AccessForm({ property }: { property: string }) {
    const { send, pending, message, errors } = useGuestRequest();
    useEffect(() => {
        const token = new URLSearchParams(location.hash.slice(1)).get('stay');
        if (token === null) return;
        history.replaceState(history.state, '', location.pathname);
        void send(access(property), { token }).then((result) => {
            if (result) location.replace(stay.url(property));
        });
    }, [property, send]);
    return (
        <Card className="gap-4 p-5 sm:p-6">
            <h2 className="text-xl font-semibold">Find my stay</h2>
            <form
                autoComplete="off"
                onSubmit={async (e) => {
                    e.preventDefault();
                    if (
                        await send(
                            access(property),
                            Object.fromEntries(new FormData(e.currentTarget)),
                        )
                    )
                        location.replace(stay.url(property));
                }}
            >
                <fieldset disabled={pending} className="grid min-w-0 gap-4">
                    <GuestField
                        name="short_code"
                        label="Booking code"
                        maxLength={12}
                        required
                        errors={errors}
                    />
                    <GuestField
                        name="email"
                        type="email"
                        label="Booking email"
                        required
                        errors={errors}
                    />
                    <InputError role="alert" message={message} />
                    <Button>
                        {pending ? 'Verifying…' : 'Continue'}
                        <ArrowRight />
                    </Button>
                </fieldset>
            </form>
            <p className="text-muted-foreground">
                Booked more than one room? Ask the front desk for a link for
                each room.
            </p>
        </Card>
    );
}
