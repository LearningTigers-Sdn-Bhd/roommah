import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useGuestRequest } from '@/hooks/use-guest-request';
import lobby from '@/routes/ai-assistant/lobby';
import stay from '@/routes/ai-assistant/stay';
export type Turn = {
    id: number;
    message: string | null;
    reply: string | null;
    at: string;
    outcome: string;
};
type Offer = {
    arrival: string;
    departure: string;
    adults: number;
    child_ages: number[];
    rooms: {
        room_type_id: number;
        rate_plan_id: number;
        room: string;
        plan: string;
        online_total: string;
        pay_at_property: string;
        currency: string;
    }[];
};
const outcomes: Record<string, string> = {
    escalated: 'Sent to the front desk.',
    failed: 'The assistant could not reply. Ask staff for help.',
    cap_reached: 'The assistant is unavailable. Ask staff for help.',
};
export function History({ turns }: { turns: Turn[] }) {
    return (
        <ol
            className="grid gap-4 break-words whitespace-pre-wrap"
            aria-live="polite"
        >
            {turns.map((t) => (
                <li key={t.id}>
                    <small>
                        <DateText value={t.at} />
                    </small>
                    <p className="rounded-lg bg-muted p-3">{t.message}</p>
                    <p className="p-2">{t.reply || outcomes[t.outcome]}</p>
                </li>
            ))}
        </ol>
    );
}
export function Chat({
    property,
    inStay = false,
}: {
    property: string;
    inStay?: boolean;
}) {
    const api = inStay ? stay : lobby;
    const { send, pending, message } = useGuestRequest();
    const [thread, setThread] = useState<string>();
    const [turns, setTurns] = useState<Turn[]>([]);
    const [offers, setOffers] = useState<Offer>();
    const [link, setLink] = useState<string>();
    return (
        <Card className="p-5">
            <details>
                <summary className="cursor-pointer font-semibold">
                    Ask the hotel assistant
                </summary>
                <p className="my-3 text-sm text-muted-foreground">
                    AI replies may be inaccurate. Keep payment details, IDs and
                    door codes private.
                </p>
                <History turns={turns} />
                {thread && (
                    <Button
                        variant="outline"
                        disabled={pending}
                        onClick={async () => {
                            const result = await send<{ turns: Turn[] }>(
                                api.show(property, {
                                    query: { thread_id: thread },
                                }),
                            );
                            if (result) setTurns(result.turns);
                        }}
                    >
                        Refresh conversation
                    </Button>
                )}
                <fieldset disabled={pending} className="grid min-w-0 gap-3">
                    {offers?.rooms?.map((r) => (
                        <Button
                            className="h-auto whitespace-normal"
                            variant="outline"
                            key={r.room_type_id + '-' + r.rate_plan_id}
                            onClick={async () => {
                                const {
                                    arrival,
                                    departure,
                                    adults,
                                    child_ages,
                                } = offers;
                                setLink(undefined);
                                const quote = await send<{ url: string }>(
                                    api.quotes.store(property),
                                    {
                                        arrival,
                                        departure,
                                        adults,
                                        child_ages,
                                        room_type_id: r.room_type_id,
                                        rate_plan_id: r.rate_plan_id,
                                    },
                                );
                                if (quote) setLink(quote.url);
                            }}
                        >
                            Get quote · {r.room} / {r.plan} · {offers.arrival} –{' '}
                            {offers.departure} · {r.currency} {r.online_total}{' '}
                            online, {r.pay_at_property} at hotel
                        </Button>
                    ))}
                    {link && /^https?:\/\//.test(link) && (
                        <a className="underline" rel="noreferrer" href={link}>
                            Open your quote
                        </a>
                    )}
                    <form
                        autoComplete="off"
                        className="flex flex-wrap gap-2"
                        onSubmit={async (e) => {
                            e.preventDefault();
                            const form = e.currentTarget;
                            const data = new FormData(
                                form,
                                (e.nativeEvent as SubmitEvent).submitter,
                            );
                            const res = await send<{
                                thread: { id: string };
                                turn: Turn;
                                offers: Offer | null;
                            }>(api.store(property), {
                                thread_id: thread,
                                message: data.get('message'),
                                handover: data.has('staff'),
                            });
                            if (res) {
                                setThread(res.thread.id);
                                setTurns((old) => [...old, res.turn]);
                                setOffers(res.offers ?? undefined);
                                setLink(undefined);
                                form.reset();
                            }
                        }}
                    >
                        <Input
                            name="message"
                            required
                            maxLength={2000}
                            aria-label="Message"
                            placeholder="How can we help?"
                        />
                        <Button>Send</Button>
                        <Button name="staff" variant="outline">
                            Ask staff
                        </Button>
                    </form>
                </fieldset>
                <p role="status">{pending ? 'Please wait…' : message}</p>
            </details>
        </Card>
    );
}
