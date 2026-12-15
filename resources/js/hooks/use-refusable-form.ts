import type { FormDataType, Page, UrlMethodPair } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FlashToast } from '@/types/ui';

/** A form that stays open, with its input and the reason, when the server refuses the action. */
export function useRefusableForm<T extends FormDataType<T>>(fields: T) {
    const form = useForm<T>(fields);
    const [refusal, setRefusal] = useState<string>();
    function send(route: UrlMethodPair, onSaved?: (page: Page) => void) {
        if (form.processing) return;
        setRefusal(undefined);
        form.submit(route, {
            preserveScroll: true,
            onError: () => {
                requestAnimationFrame(() =>
                    document
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                );
            },
            onSuccess: (page) => {
                // ActionRefused redirects back with an error toast, not validation errors.
                const toast = page.flash.toast as FlashToast | undefined;
                if (toast?.type === 'error') {
                    form.setDefaults({}); // Keep the original dirty baseline on a refused save.
                    setRefusal(toast.message);
                    return;
                }
                onSaved?.(page);
            },
        });
    }
    return { ...form, refusal, send };
}
