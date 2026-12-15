import { HttpNetworkError, HttpResponseError } from '@inertiajs/core';
import { http } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { quote } from '@/actions/App/Http/Controllers/Reservations/BookingQuoteController';
import type {
    BookingLineDraft,
    BookingQuoteResult,
} from '@/features/reservations/create-types';

export function useLineQuote({
    property,
    line,
    arrivalDate,
    departureDate,
    companyId,
    sellUnit,
}: {
    property: string;
    line: BookingLineDraft;
    arrivalDate: string;
    departureDate: string;
    companyId: string;
    sellUnit?: string;
}) {
    const [quoting, setQuoting] = useState(false);
    const [result, setResult] = useState<BookingQuoteResult | null>(null);
    const [quoteError, setQuoteError] = useState<string | null>(null);

    useEffect(() => {
        if (
            !line.room_type_id ||
            !line.rate_plan_id ||
            !arrivalDate ||
            !departureDate
        ) {
            setResult(null);
            setQuoteError(null);
            return;
        }

        const timer = setTimeout(() => {
            setQuoting(true);
            setQuoteError(null);
            const childAges = line.child_ages
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean)
                .map(Number)
                .filter((n) => Number.isInteger(n) && n >= 0 && n <= 17);

            void http
                .getClient()
                .request({
                    ...quote(property),
                    data: {
                        room_type_id: Number(line.room_type_id),
                        rate_plan_id: Number(line.rate_plan_id),
                        arrival_date: arrivalDate,
                        departure_date: departureDate,
                        adults: Math.max(1, Number(line.adults) || 1),
                        child_ages: childAges,
                        beds:
                            sellUnit === 'bed'
                                ? Math.max(1, Number(line.beds) || 1)
                                : 1,
                        company_id: companyId ? Number(companyId) : null,
                        override_total: line.override_total || null,
                    },
                    headers: { Accept: 'application/json' },
                })
                .then((res) => {
                    setResult(JSON.parse(res.data) as BookingQuoteResult);
                })
                .catch((err: unknown) => {
                    if (err instanceof HttpResponseError) {
                        const body = err.response.headers[
                            'content-type'
                        ]?.includes('application/json')
                            ? (JSON.parse(err.response.data) as {
                                  message?: string;
                              })
                            : {};
                        setQuoteError(
                            body.message ??
                                `Quote failed (${err.response.status}).`,
                        );
                    } else if (err instanceof HttpNetworkError) {
                        setQuoteError('Could not load live quote.');
                    }
                })
                .finally(() => setQuoting(false));
        }, 350);

        return () => clearTimeout(timer);
    }, [
        property,
        line.room_type_id,
        line.rate_plan_id,
        line.adults,
        line.child_ages,
        line.beds,
        line.override_total,
        arrivalDate,
        departureDate,
        companyId,
        sellUnit,
    ]);

    return { quoting, result, quoteError };
}
