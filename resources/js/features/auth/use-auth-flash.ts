import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FlashToast } from '@/types/ui';

function readFlashToast(
    flash: Record<string, unknown> | undefined,
): FlashToast | null {
    const candidate = flash?.toast as FlashToast | undefined;

    if (
        candidate &&
        typeof candidate.message === 'string' &&
        candidate.message.length > 0
    ) {
        return candidate;
    }

    return null;
}

export function useAuthFlash(): FlashToast | null {
    const page = usePage();
    const initial = readFlashToast(page.flash);
    const [flashToast, setFlashToast] = useState<FlashToast | null>(initial);

    useEffect(() => {
        setFlashToast(readFlashToast(page.flash));
    }, [page.flash]);

    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash as
                | Record<string, unknown>
                | undefined;
            const next = readFlashToast(flash);

            if (next) {
                setFlashToast(next);
            }
        });
    }, []);

    return flashToast;
}
