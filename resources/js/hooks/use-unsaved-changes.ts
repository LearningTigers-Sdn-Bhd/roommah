import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type PendingVisit = {
    url: URL;
    method: string;
};

export function useUnsavedChanges(isDirty: boolean, preservedPath?: string) {
    const [pendingVisit, setPendingVisit] = useState<PendingVisit | null>(null);
    const bypassRef = useRef(false);

    useEffect(() => {
        if (!isDirty) {
            return;
        }

        const handleBeforeUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };

        window.addEventListener('beforeunload', handleBeforeUnload);

        const removeListener = router.on('before', (event) => {
            if (bypassRef.current) {
                return;
            }

            const visit = event.detail.visit;

            if (
                visit.method.toLowerCase() !== 'get' ||
                (preservedPath &&
                    visit.preserveState &&
                    visit.url.pathname ===
                        new URL(preservedPath, window.location.href).pathname)
            ) {
                return;
            }

            event.preventDefault();
            setPendingVisit({ url: visit.url, method: visit.method });
        });

        return () => {
            window.removeEventListener('beforeunload', handleBeforeUnload);
            removeListener();
        };
    }, [isDirty, preservedPath]);

    function confirmDiscard() {
        if (!pendingVisit) {
            return;
        }

        const target = pendingVisit.url.href;
        bypassRef.current = true;
        setPendingVisit(null);
        router.visit(target, {
            onFinish: () => {
                bypassRef.current = false;
            },
        });
    }

    return {
        dialogOpen: pendingVisit !== null,
        setDialogOpen: (open: boolean) => {
            if (!open) {
                setPendingVisit(null);
            }
        },
        confirmDiscard,
    };
}
