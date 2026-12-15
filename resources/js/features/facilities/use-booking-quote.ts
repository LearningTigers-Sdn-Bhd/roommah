import { HttpNetworkError, HttpResponseError } from '@inertiajs/core';
import { http } from '@inertiajs/react';
import { useState } from 'react';
import { quote } from '@/actions/App/Http/Controllers/Facilities/ReservationFacilitiesController';

export type QuoteResponse = {
    amount: string | null;
    total: string | null;
    refusal: string | null;
    message: string | null;
};

export function useBookingQuote(property: string) {
    const [quoting, setQuoting] = useState(false);
    const [quoteResult, setQuoteResult] = useState<QuoteResponse | null>(null);

    async function loadQuote(payload: object) {
        if (quoting) return;
        setQuoting(true);
        try {
            const response = await http.getClient().request({
                ...quote(property),
                data: payload,
                headers: { Accept: 'application/json' },
            });
            setQuoteResult(JSON.parse(response.data) as QuoteResponse);
        } catch (error) {
            if (error instanceof HttpResponseError) {
                const body = error.response.headers['content-type']?.includes(
                    'application/json',
                )
                    ? (JSON.parse(error.response.data) as { message?: string })
                    : {};
                setQuoteResult({
                    amount: null,
                    total: null,
                    refusal: 'error',
                    message:
                        body.message ??
                        `Quote failed (${error.response.status}).`,
                });
            } else if (error instanceof HttpNetworkError) {
                setQuoteResult({
                    amount: null,
                    total: null,
                    refusal: 'network',
                    message: 'Could not load quote. Check your connection.',
                });
            } else {
                throw error;
            }
        } finally {
            setQuoting(false);
        }
    }

    return { quoting, quoteResult, setQuoteResult, loadQuote };
}
