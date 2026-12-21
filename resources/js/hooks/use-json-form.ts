import {
    HttpNetworkError,
    HttpResponseError,
    type FormDataErrors,
    type FormDataType,
    type UrlMethodPair,
} from '@inertiajs/core';
import { http, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';

// useHttp treats every 422 as field validation and drops business refusals ({ error, code }).
export function useJsonForm<T extends FormDataType<T>>(initial: T) {
    const form = useForm<T>(initial);
    const busy = useRef(false);
    const [processing, setProcessing] = useState(false);
    const [refusal, setRefusal] = useState<string>();
    function finish() {
        busy.current = false;
        setProcessing(false);
    }
    function send(
        route: UrlMethodPair,
        onSuccess?: (body: string) => void,
        /** Sends these instead of the form data, for a one-tap action. */
        data?: Record<string, unknown>,
    ) {
        if (busy.current) return;
        busy.current = true;
        setProcessing(true);
        setRefusal(undefined);
        form.clearErrors();
        void http
            .getClient()
            .request({
                ...route,
                data: data ?? form.data,
                headers: { Accept: 'application/json' },
            })
            .then(
                (response) => {
                    router.reload({
                        onSuccess: () => onSuccess?.(response.data),
                        onFinish: finish,
                    });
                },
                (error: unknown) => {
                    finish();
                    if (error instanceof HttpNetworkError) {
                        setRefusal(
                            'Connection lost. Refresh to check whether the change was saved.',
                        );
                        return;
                    }
                    if (!(error instanceof HttpResponseError)) throw error;
                    const { data, headers, status } = error.response;
                    const body: {
                        errors?: Record<string, string[]>;
                        message?: string;
                        refusals?: Record<string, { message: string }>;
                        error?: string | { message: string };
                    } = headers['content-type']?.includes('application/json')
                        ? JSON.parse(data)
                        : {};
                    if (body.errors) {
                        form.setError(
                            Object.fromEntries(
                                Object.entries(body.errors).map(
                                    ([key, messages]) => [key, messages[0]],
                                ),
                            ) as FormDataErrors<T>,
                        );
                    } else
                        setRefusal(
                            (typeof body.error === 'string'
                                ? body.error
                                : body.error?.message) ??
                                body.message ??
                                (body.refusals &&
                                    Object.values(body.refusals)
                                        .map(({ message }) => message)
                                        .join(' ')) ??
                                'Request failed (' +
                                    status +
                                    '). Refresh and try again.',
                        );
                },
            );
    }
    return { ...form, processing, refusal, send };
}
