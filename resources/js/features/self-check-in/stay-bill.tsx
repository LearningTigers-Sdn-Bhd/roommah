import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import InputError from '@/components/app/input-error';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { bill, receipt } from '@/routes/self-check-in';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { PaymentButton } from './payment-button';
type Bill = {
    currency: string;
    balance: string | null;
    assistanceRequired: boolean;
    lines: { date: string; kind: string; amount: string }[];
    receipts?: { id: number; number: string }[];
};
type Receipt = {
    number: string;
    amount: string;
    receivedOn: string;
    currency: string;
};
export function StayBill({
    property,
    checkedIn,
}: {
    property: string;
    checkedIn: boolean;
}) {
    const { currencyDecimals } = usePage().props;
    const [data, setData] = useState<Bill>();
    const [proof, setProof] = useState<Receipt>();
    const { send, message, pending } = useGuestRequest();
    async function refresh() {
        setProof(undefined);
        setData(await send<Bill>(bill(property)));
    }
    return (
        <Card className="gap-4 p-5">
            <h2 className="text-xl font-semibold">Your bill</h2>
            <Button variant="outline" disabled={pending} onClick={refresh}>
                {pending
                    ? 'Loading…'
                    : data
                      ? 'Refresh bill'
                      : 'View bill and receipts'}
            </Button>
            {data && (
                <>
                    {data.assistanceRequired ? (
                        <p>Ask the front desk for your itemised bill.</p>
                    ) : (
                        <>
                            {data.lines.length === 0 && (
                                <p>No charges posted yet.</p>
                            )}
                            <ul className="divide-y">
                                {data.lines.map((line, i) => (
                                    <li
                                        key={i}
                                        className="flex flex-wrap justify-between gap-2 py-2"
                                    >
                                        <span>
                                            <DateText value={line.date} /> ·{' '}
                                            {line.kind.replaceAll('_', ' ')}
                                        </span>
                                        <MoneyText
                                            amount={line.amount}
                                            currency={data.currency}
                                            decimals={currencyDecimals!}
                                        />
                                    </li>
                                ))}
                            </ul>
                            {data.balance !== null && (
                                <p className="flex flex-wrap justify-between gap-2 font-semibold">
                                    Balance
                                    <MoneyText
                                        amount={data.balance}
                                        currency={data.currency}
                                        decimals={currencyDecimals!}
                                    />
                                </p>
                            )}
                            {data.receipts?.map((r) => (
                                <Button
                                    key={r.id}
                                    variant="outline"
                                    disabled={pending}
                                    onClick={async () =>
                                        setProof(
                                            await send<Receipt>(
                                                receipt([property, r.id]),
                                            ),
                                        )
                                    }
                                >
                                    Receipt {r.number}
                                </Button>
                            ))}
                            {proof && (
                                <div
                                    role="status"
                                    className="rounded-lg bg-muted p-4"
                                >
                                    Receipt {proof.number} ·{' '}
                                    <DateText value={proof.receivedOn} /> ·{' '}
                                    <MoneyText
                                        amount={proof.amount}
                                        currency={proof.currency}
                                        decimals={currencyDecimals!}
                                    />
                                </div>
                            )}
                        </>
                    )}
                    {!checkedIn && (
                        <p className="text-muted-foreground">
                            Arrival payments can include a deposit or taxes not
                            yet on your bill. Review the amount before paying.
                        </p>
                    )}
                    {(!checkedIn || !data.assistanceRequired) && (
                        <PaymentButton disabled={pending} onPaid={refresh} />
                    )}
                </>
            )}
            <InputError role="alert" message={message} />
        </Card>
    );
}
