import {
    HttpNetworkError,
    HttpResponseError,
    type UrlMethodPair,
} from '@inertiajs/core';
import { http } from '@inertiajs/react';
import { useState } from 'react';

type Errors = Record<string, string>;
type ResponseBody = {
    refusal?: string | null;
    message?: string;
    errors?: Record<string, string[] | string>;
};

// Previews return domain refusals on either 200 or 422. useHttp only keeps validation errors on 422.
export function useDetailPreview<T>(data: object) {
    const [pending, setPending] = useState(false);
    const [preview, setPreview] = useState<{
        data: object;
        result?: T;
        errors: Errors;
    }>();
    const current = preview?.data === data ? preview : undefined;
    async function load(route: UrlMethodPair, payload: object = data) {
        if (pending) return;
        setPending(true);
        setPreview(undefined);
        try {
            setPreview({
                data,
                ...(await requestDetailPreview<T>(route, payload)),
            });
        } finally {
            setPending(false);
        }
    }
    return { pending, load, preview: current?.result, errors: current?.errors };
}

export async function requestDetailPreview<T>(
    route: UrlMethodPair,
    payload: object,
): Promise<{ result?: T; errors: Errors }> {
    try {
        const response = await http.getClient().request({
            ...route,
            data: route.method === 'get' ? undefined : payload,
            headers: { Accept: 'application/json' },
        });
        const result: T & ResponseBody = JSON.parse(response.data);
        const errors = fieldErrors(result);
        return {
            errors,
            result: Object.keys(errors).length ? undefined : result,
        };
    } catch (error) {
        if (error instanceof HttpResponseError) {
            const { data: body, headers, status } = error.response;
            const response: ResponseBody = headers['content-type']?.includes(
                'application/json',
            )
                ? JSON.parse(body)
                : {};
            const errors = fieldErrors(response);
            if (!Object.keys(errors).length)
                errors.form =
                    response.message ??
                    'Request failed (' + status + '). Refresh and try again.';
            return { errors };
        } else if (
            error instanceof HttpNetworkError ||
            error instanceof SyntaxError
        ) {
            return {
                errors: {
                    form: 'Could not load the preview. Check your connection and try again.',
                },
            };
        } else throw error;
    }
}

function fieldErrors(body: ResponseBody): Errors {
    if (body.refusal) return { form: body.refusal };
    return Object.fromEntries(
        Object.entries(body.errors ?? {}).map(([key, value]) => [
            key,
            typeof value === 'string' ? value : value[0],
        ]),
    );
}
