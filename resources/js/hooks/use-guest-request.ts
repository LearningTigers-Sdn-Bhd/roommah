import { HttpResponseError } from '@inertiajs/core';
import { http } from '@inertiajs/react';
import { useCallback, useRef, useState } from 'react';
import type { RouteDefinition } from '@/wayfinder';

type Endpoint = RouteDefinition<'get' | 'post' | 'put' | 'delete'>;
type Refusal = {
    message?: string;
    error?: string | { code: string; message: string };
    errors?: Record<string, string[]>;
};
export function useGuestRequest() {
    const busy = useRef(false);
    const [pending, setPending] = useState(false);
    const [message, setMessage] = useState('');
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const send = useCallback(
        async <T>(
            endpoint: Endpoint,
            data?: object,
        ): Promise<T | undefined> => {
            if (busy.current) return;
            busy.current = true;
            setPending(true);
            setMessage('');
            setErrors({});
            try {
                const response = await http.getClient().request({
                    ...endpoint,
                    data,
                    headers: { Accept: 'application/json' },
                });
                return response.status === 204
                    ? ({} as T)
                    : (JSON.parse(response.data) as T);
            } catch (e) {
                if (e instanceof HttpResponseError) {
                    const { response } = e;
                    const body: Refusal = response.headers[
                        'content-type'
                    ]?.includes('application/json')
                        ? JSON.parse(response.data)
                        : {};
                    const reason =
                        typeof body.error === 'string'
                            ? body.error
                            : body.error?.message;
                    const fields = body.errors ?? {};
                    setErrors(fields);
                    setMessage(
                        response.status === 429
                            ? 'Too many attempts. Wait a few minutes before trying again.'
                            : response.status === 419
                              ? 'Your session expired. Refresh the page and try again.'
                              : response.status === 404
                                ? (reason ??
                                  'Access unavailable. Refresh the page or request a new stay link from the front desk.')
                                : reason ||
                                  Object.values(fields).flat().join(' ') ||
                                  body.message ||
                                  'Unable to finish. Please ask the front desk.',
                    );
                } else
                    setMessage(
                        'Could not confirm the result. Check your connection and refresh before trying again.',
                    );
            } finally {
                busy.current = false;
                setPending(false);
            }
        },
        [],
    );
    return { send, pending, message, errors, setMessage };
}
