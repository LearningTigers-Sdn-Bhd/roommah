import { HttpNetworkError, HttpResponseError } from '@inertiajs/core';
import { http } from '@inertiajs/react';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import {
    quoteDiscount,
    storeDiscount,
} from '@/actions/App/Http/Controllers/Reservations/ReservationFolioController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { MoneyText } from '@/components/app/money-text';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';

type DiscountQuoteResult = {
    fingerprint: string;
    total: string;
    lines: { description: string; amount: string }[];
};

import events from '@/routes/events';

export function ApplyDiscountDialog({
    property,
    reservationId,
    eventId,
    folioId,
    discounts,
    currency,
    decimals,
    onClose,
}: {
    property: string;

    folioId: number;
    discounts: App.Data.Folio.FolioTabData['discounts'];
    currency: string;
    decimals: number;
    onClose: () => void;
} & (
    | { reservationId: number; eventId?: never }
    | { eventId: number; reservationId?: never }
)) {
    const [quoting, setQuoting] = useState(false);
    const [quoteError, setQuoteError] = useState<string | null>(null);
    const [quote, setQuote] = useState<DiscountQuoteResult | null>(null);

    const form = useRefusableForm({
        discount_id: discounts[0] ? String(discounts[0].id) : '',
        amount: discounts[0]?.value ?? '',
        fingerprint: '',
    });

    const selected = discounts.find(
        (d) => String(d.id) === form.data.discount_id,
    );
    const params = { property, reservation: reservationId!, folio: folioId };

    async function loadQuote() {
        if (quoting || !form.data.discount_id) return;
        setQuoting(true);
        setQuoteError(null);
        try {
            const res = await http.getClient().request({
                ...(eventId
                    ? events.folios.discounts.quote([
                          property,
                          eventId,
                          folioId,
                      ])
                    : quoteDiscount(params)),
                data: {
                    discount_id: Number(form.data.discount_id),
                    amount: form.data.amount || null,
                },
                headers: { Accept: 'application/json' },
            });
            const parsed = JSON.parse(res.data) as {
                quote: DiscountQuoteResult;
            };
            setQuote(parsed.quote);
            form.setData('fingerprint', parsed.quote.fingerprint);
        } catch (err) {
            if (err instanceof HttpResponseError) {
                const body = err.response.headers['content-type']?.includes(
                    'application/json',
                )
                    ? (JSON.parse(err.response.data) as { message?: string })
                    : {};
                setQuoteError(
                    body.message ?? `Quote failed (${err.response.status}).`,
                );
            } else if (err instanceof HttpNetworkError) {
                setQuoteError('Could not load discount quote.');
            } else {
                throw err;
            }
        } finally {
            setQuoting(false);
        }
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-lg">
                <DialogHeader className="pr-5">
                    <DialogTitle>Apply discount</DialogTitle>
                    <DialogDescription>
                        Preview the server-calculated discount before posting to
                        the folio.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (form.processing || !quote) return;
                        form.send(
                            eventId
                                ? events.folios.discounts.store([
                                      property,
                                      eventId,
                                      folioId,
                                  ])
                                : storeDiscount(params),
                            onClose,
                        );
                    }}
                >
                    <Field>
                        <FieldLabel htmlFor="discount_id">Discount</FieldLabel>
                        <EnumSelect
                            id="discount_id"
                            value={form.data.discount_id}
                            options={discounts.map((d) => ({
                                value: String(d.id),
                                label: d.name,
                            }))}
                            onValueChange={(value) => {
                                const found = discounts.find(
                                    (d) => String(d.id) === value,
                                );
                                setQuote(null);
                                form.setData({
                                    discount_id: value,
                                    amount: found?.value ?? '',
                                    fingerprint: '',
                                });
                            }}
                        />
                        <InputError
                            role="alert"
                            message={form.errors.discount_id}
                        />
                    </Field>
                    {(selected?.allow_override || !selected?.value) && (
                        <Field>
                            <FieldLabel htmlFor="discount_amount">
                                Amount / value
                            </FieldLabel>
                            <MoneyInput
                                id="discount_amount"
                                currency={currency}
                                decimals={decimals}
                                value={form.data.amount}
                                onValueChange={(val) => {
                                    setQuote(null);
                                    form.setData('amount', val);
                                }}
                            />
                            <InputError
                                role="alert"
                                message={form.errors.amount}
                            />
                        </Field>
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
                        <div role="status">
                            {quoteError ? (
                                <span className="text-destructive">
                                    {quoteError}
                                </span>
                            ) : quote ? (
                                <span>
                                    Discount total:{' '}
                                    <MoneyText
                                        amount={quote.total}
                                        currency={currency}
                                        decimals={decimals}
                                    />
                                </span>
                            ) : (
                                <span className="text-muted-foreground">
                                    Preview discount before applying.
                                </span>
                            )}
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={quoting || !form.data.discount_id}
                            onClick={() => void loadQuote()}
                        >
                            {quoting ? 'Quoting…' : 'Preview discount'}
                        </Button>
                    </div>
                    {Object.entries(form.errors)
                        .filter(([k]) => !['discount_id', 'amount'].includes(k))
                        .map(([k, msg]) => (
                            <InputError
                                key={k}
                                role="alert"
                                message={
                                    typeof msg === 'string' ? msg : undefined
                                }
                            />
                        ))}
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        disabled={!quote}
                        label="Apply discount"
                        onCancel={onClose}
                    />
                </form>
            </DialogContent>
        </Dialog>
    );
}
