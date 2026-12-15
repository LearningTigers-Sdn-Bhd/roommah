import type { HttpExceptionResponse } from '@inertiajs/core';

export function retryAfterSeconds(
    response: HttpExceptionResponse,
): number | null {
    const seconds = Number.parseInt(response.headers['retry-after'] ?? '', 10);

    return seconds > 0 ? seconds : null;
}

export function rateLimitMessage(seconds: number | null): string {
    return seconds === null
        ? 'Too many attempts. Wait a minute and try again.'
        : `Too many attempts. Wait ${seconds} seconds and try again.`;
}
